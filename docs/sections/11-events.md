## Events

| Event | Properties | Dispatched when |
| --- | --- | --- |
| `CategoryCreated` | `category` | A category is created |
| `CategoryMoved` | `category`, `previousParentKey` | A category moves to another parent (also for children moved by `reparent`) |
| `CategoryDeleted` | `category` | A category is deleted (each one, the deepest first, with `cascade`) |
| `CategoriesAttached` | `model`, `categories` | Categories are attached to a model, with the ones actually attached |
| `CategoriesDetached` | `model`, `categories` | Categories are detached from a model, with the ones actually detached |
| `CategoriesSynced` | `model`, `attached`, `detached` | `syncCategories()` changed something |
| `PrimaryCategoryChanged` | `model`, `category`, `previous` | The primary category changed (`category` is `null` when cleared) |

All of them live in `Pharaonic\Laravel\Categories\Events`. A write that changes nothing dispatches nothing.

```php title="app/Providers/EventServiceProvider.php"
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Categories\Events\CategoryMoved;

Event::listen(CategoryMoved::class, function (CategoryMoved $event) {
    cache()->forget('category-menu');
});
```

### After the commit

Inside a database transaction, the events wait for the outermost transaction on the categories connection to commit, and are dropped when it rolls back. A listener never sees a change that didn't happen.

```php title="Example"
DB::transaction(function () use ($product, $phones) {
    $product->attachCategory($phones);
    // CategoriesAttached is not dispatched yet
});
// dispatched here, after the commit
```

### Turning events off

```php title="Example"
use Pharaonic\Laravel\Categories\Models\Category;

Category::withoutCategoryEvents(function () use ($rows) {
    foreach ($rows as $row) {
        Category::create($row);
    }
});
```

The scope nests and restores the previous state even when the callback throws. A change made inside it stays silent when its transaction commits after the scope ended. Laravel's own model events are not affected. Set `events` to `false` to turn the package events off everywhere.
