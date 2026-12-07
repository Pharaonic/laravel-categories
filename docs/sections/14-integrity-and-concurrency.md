## Integrity and Concurrency

The tree, the links and the primary flag stay consistent when requests and jobs write at the same moment. The package relies on database constraints and row locks, not on checks that a concurrent write could slip past.

### The tree

- Every tree write (create, move, delete, reorder) locks the rows of the categories it depends on and of all their ancestors. Two writes that could build a cycle, or that build on a chain another write is moving, share a locked row and run one after the other.
- Every read a tree write depends on is a locking read, so it sees committed rows. This matters on MySQL and MariaDB, whose default isolation (REPEATABLE READ) would otherwise answer from an older snapshot.
- The closure table has a primary key on (ancestor, descendant), and `parent_id` is a foreign key without `ON DELETE`: the database refuses a category deleted before its children.

### Slugs, links and the primary category

- `slug` has a unique index. Two writers that share no locked row (the same name in two separate trees) can pick the same slug; the second write runs again and gets the next slug.
- `categorizables` has a unique index on the model and category. The writes of one model run one after the other under a row lock.
- One primary category per model is a unique index on the model and `is_primary`, which stores `true` or `NULL`. SQL Server gets a filtered unique index instead.

### Retries

A write that loses a race (a deadlock, a lock timeout, a chain changed meanwhile, a slug taken meanwhile) runs again, up to 5 times, when it opened the transaction. Inside your own transaction it runs once, in a savepoint, and raises `RetryableWriteException`: retry your transaction.

```php title="Example"
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Exceptions\RetryableWriteException;

retry(3, function () use ($product, $phones) {
    DB::transaction(function () use ($product, $phones) {
        $product->setPrimaryCategory($phones);
        // other writes of yours
    });
}, 50, function ($exception) {
    return $exception instanceof RetryableWriteException;
});
```

### Long-running processes

Under Octane and queue workers, nothing one request or job leaves behind reaches the next. The tracker that holds events until the commit belongs to the request or job (`scoped()` on Laravel 8 and later). The event switch restores itself even when a callback throws. Configuration is read on every call.

:::info Tested engines
The test suite, including races between separate PHP processes, runs on SQLite, MySQL 8.4, MariaDB 11 and PostgreSQL 16. SQL Server is supported by the migrations but not covered by the tests.
:::
