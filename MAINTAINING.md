# Maintaining This Package

This file records package-specific maintainer facts that are safe to keep in the public repository.

## Purpose

Hierarchical categories for any Eloquent model through the `HasCategories` trait: typed and untyped categories in a closure-table tree, sibling order, moves, three policies for deleting a category with children, per-model order, one primary category per model, and translated names through a custom model. Three tables: `categories`, `category_closure` (every ancestor of every category) and `categorizables` (one row per categorized model and category). It replaces `pharaonic/laravel-categorizable`; its data is not imported.

## Supported Laravel lines

One branch per Laravel major, from `6.x` to the newest major. Each line's PHP range, `illuminate/*` constraint, and tools follow the Pharaonic Laravel line table. `6.x` runs PHPUnit; later lines run Pest.

## Core library

None. `pharaonic/laravel-sluggable` (required) makes the slugs; `pharaonic/laravel-translatable` (optional, suggested) translates names and descriptions through a custom category model. The package never references a Translatable class: `Models\Category` calls Translatable's methods by name when the model has them, and `tests/Feature/OptionalDependencyTest.php` runs it in a process that cannot load Translatable.

## Public API invariants

Configuration keys (`pharaonic.categories.*`), publish tags, and registered Blade, Artisan, macro, and validation names are public API.

- Configuration: `connection`, `models.{category,categorizable}`, `tables.{categories,category_closure,categorizables}`, `category_key_type` (`integer`, `uuid`, `ulid`), `key_type` (`integer`, `uuid`, `ulid`, `string`), `events`, `slug`, `children_on_delete` (`restrict`, `cascade`, `reparent`), `cleanup_on_soft_delete`, `cleanup_on_force_delete`.
- Publish tags: `pharaonic`, `laravel-categories`, `pharaonic-config`, `categories-config`, `pharaonic-migrations`, `categories-migrations`, `pharaonic-translations`, and `categories-translations`. The configuration publishes to `config/pharaonic/categories.php`.
- Translations: `resources/lang/{en,ar}/messages.php`, namespace `categories`; the keys are public API.
- Artisan: `categories:repair`, a dry run unless `--apply` is given; exit code 1 when a parent chain loops, 0 otherwise.
- `Concerns\HasCategories`: `categories()`, `categoriesOfType()`, `attachCategory()`, `attachCategories()`, `detachCategory()`, `detachCategories()`, `syncCategories()`, `clearCategories()`, `hasCategory()`, `hasAnyCategories()`, `hasAllCategories()`, `reorderCategories()`, `primaryCategory()`, `setPrimaryCategory()`, and the scopes `withAnyCategories`, `withAllCategories`, `withoutCategories`, `withoutAnyCategories`, `withCategoriesCount`.
- `Models\Category`: the constants `ANY_TYPE` (`'*'`) and `NAME_LENGTH`; `parent()`, `children()`, `ancestors()`, `descendants()`, `categorizables()`, `models()`, `moveTo()` (a parent model or key), `isDescendantOf()`, `subtree()`; the scopes `ofType`, `roots`, `ordered`; the static `tree()`, `reorder()`, `withoutCategoryEvents()`. Slug lookups are Laravel Sluggable's own (`findBySlug()`, `whereSlug`). `Models\Categorizable`, whose `is_primary` reads as a boolean.
- Input: a category is a `Category` model or its key: an integer or a string of digits for integer keys, a UUID or ULID string (any case) for those key types. A string is never a name or a slug. Attach, sync and `setPrimaryCategory()` refuse a missing category with `ModelNotFoundException`; detach, reads and scopes do not match it. A type of `null` means untyped; reads, sync and clear take `Category::ANY_TYPE` (every type) when the type is omitted.
- `syncCategories()` returns `attached` and `detached` collections.
- Events, all dispatched after the outermost commit: `CategoryCreated`, `CategoryMoved`, `CategoryDeleted`, `CategoriesAttached`, `CategoriesDetached`, `CategoriesSynced`, `PrimaryCategoryChanged`.
- Exceptions: `CategoryTreeException`, `RetryableWriteException`.
- `Support\*`, `Actions\*` and `Relations\CategoriesMorphToMany` are internal.

## Package-specific constraints

- The migrations `2026_12_06_000001_create_pharaonic_categories_table.php`, `..._000002_create_pharaonic_category_closure_table.php` and `..._000003_create_pharaonic_categorizables_table.php` (classes `CreatePharaonicCategoriesTable`, `CreatePharaonicCategoryClosureTable`, `CreatePharaonicCategorizablesTable`) never change; later schema changes go in new migrations. Their shared column helpers live in `Support\CategoryTables`; a UUID or ULID primary key is an explicit `primary()` command, because a fluent one would come after the `parent_id` foreign key that references it. Each refuses to run over an existing table: applications and `pharaonic/laravel-categorizable` often have a `categories` table.
- The tree is `parent_id` plus the closure table. `Category::save()` and `delete()` keep both in step in one transaction; `categories:repair` rebuilds the closure from `parent_id` after changes made outside the package. `parent_id` is a foreign key without `ON DELETE`: the package deletes the deepest categories first, or moves the children before it deletes their parent.
- Every tree write locks the category rows of the chains it depends on (`Support\CategoryTree::lockChains()`): the category it changes, the parent it reads the ancestors of, and their ancestors. Two writes that could make a cycle, or build on a chain another write is moving, share a locked row and run one after the other. The chains are read again under the lock; a change in between raises `RetryableWriteException`, and the write runs again when it opened the transaction. Every read a tree write depends on (chains, ancestors, subtree, cycle check, parent, children, sibling positions) is a locking read through `CategoryTree::current()`: MySQL and MariaDB default to REPEATABLE READ, where a plain read returns the snapshot of the transaction's first plain read, older than the write that held the lock. No such read uses `DISTINCT`, `EXISTS` or an aggregate, which PostgreSQL refuses with `FOR UPDATE`.
- A failed `Category::save()`, `delete()` or `moveTo()` puts the model's attributes, original, changes and `exists` back as they were, so a second run, or a later save, starts from the same state. A `deleting` listener that cancels a delete rolls back the children already handled.
- One primary category per model: `is_primary` is stored as `true` or `NULL`, and the unique `(categorizable_type, categorizable_id, is_primary)` index allows any number of `NULL`s on MySQL, MariaDB, PostgreSQL and SQLite. SQL Server counts `NULL`s as equal, so the migration makes a filtered unique index there instead (not covered by CI). `setPrimaryCategory()` also runs under the model's row lock and clears the previous primary first.
- On MySQL and MariaDB the identity columns (`type`, `slug`, `categorizable_type`, a string `categorizable_id`) use the binary collation of the connection's charset. The other drivers compare exactly.
- Untyped categories store the empty string in `type`, never NULL. The API turns `''` back into `null`, and refuses `''` and `'*'` as types. A saved category's type never changes: its tree lives inside one type.
- Slugs come from Sluggable, which checks uniqueness across the whole table: the same name in two places gets `phones` and `phones-2`. The database index is unique on `slug`. Sluggable checks with a plain read, so two writers that share no locked row can pick the same slug: `Category::save()` turns the unique violation into `RetryableWriteException` when another category holds the slug, and the write runs again with the next one.
- Writes (attach, detach, sync, primary, tree writes) run in `Support\TransactionRunner`, as in `laravel-tags`: retried up to 5 times on a lost race when they opened the transaction, once in a savepoint inside a caller's transaction. Errors are classified from SQLSTATE and driver codes, never from a message that carries bindings.
- Row locks go through `Support\RowLocker`: SQLite has no row locks, so there a transaction first takes the database's write lock with a write that changes nothing.
- Events follow `Support\Transactions`, as in `laravel-tags` and `laravel-likes`: after the outermost commit on the categories connection, dropped on rollback, decided when the change is made (`Support\EventSwitch`).
- Octane and long-running workers: the after-commit tracker (`Support\Transactions`) is bound with `scoped()` where the container has it (Laravel 8+), so every request and job gets its own; on 6.x and 7.x, which have no Octane, it is a singleton that drops the entries of a transaction a failed job left open when the connection's next transaction begins. `EventSwitch` restores its counter in `finally`. Configuration is read on every call, never cached in a static. The transaction listeners, registered once on the booted application, and the dispatch both resolve the tracker from the current container (`Transactions::current()`), so under Octane they share the tracker of the copy serving the request, never one each. `tests/Feature/LifecycleTest.php` covers per-request application copies (including a base application that already holds a tracker), consecutive requests, an abandoned transaction and a failed operation in the same process.
- `ConcurrencyTest` runs separate PHP processes against a shared database: a SQLite file by default, MySQL, MariaDB or PostgreSQL through the `CATEGORIES_DB*` environment variables (the `databases` job of `.github/workflows/build.yml`). The worker exits 1 on any unexpected exception.
- `phpstan.neon.dist` also analyses `tests/Fixtures`: PHPStan analyses a trait only through a class that uses it.
- From `10.x` on, the package ships Laravel Boost resources: `resources/boost/guidelines/core.blade.php` and `resources/boost/skills/categories-development/SKILL.md`, checked by `tests/Unit/BoostResourcesTest.php`, which also renders the guideline through Blade. Boost compiles the guideline with Blade, so every code snippet sits inside `@verbatim`. They describe only public API, stay the same on every line from `10.x` except the guideline's note on which Boost installs the skill, and change with the API. The lines below `10.x` have none, because Boost needs Laravel 10.
- From `7.x` the tests are Pest files. A test that changes the configuration before the database is migrated adds a trait from `tests/Concerns` with `uses()`; the tests that run inside RefreshDatabase's transaction are in `tests/RefreshDatabase`, under `tests/RefreshDatabaseTestCase.php`. A Pest dataset calls a closure it holds, so a dataset never holds the closures a test needs.

## Branch notes

Fixes land on the oldest affected line and are ported to every later line and `develop`.

## Documentation

https://pharaonic.dev/packages/laravel/categories

Keep this file factual and package-specific. General Pharaonic engineering policy belongs in the private engineering repository, not here.
