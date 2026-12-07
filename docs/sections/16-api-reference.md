## API Reference

Categories are given as a `Category` model or its key, or a list or collection of them. A type is a string, `null` for untyped, or `Category::ANY_TYPE` for every type.

### HasCategories

| Method | Description | Returns |
| --- | --- | --- |
| `categories()` | The model's categories, in the model's order, with `pivot` (`position`, `is_primary`) | `MorphToMany` |
| `categoriesOfType(?string $type)` | The categories of a type, from the loaded relation | `Collection` |
| `attachCategory($category)` | Attach one category | `Category` |
| `attachCategories($categories)` | Attach categories after the others, in order | `Collection` (the categories given) |
| `detachCategory($category)` | Detach one category | `bool` (had it) |
| `detachCategories($categories)` | Detach categories | `int` (how many) |
| `syncCategories($categories, ?string $type = Category::ANY_TYPE)` | Make these the model's categories within the type | `array{attached, detached}` |
| `clearCategories(?string $type = Category::ANY_TYPE)` | Detach every category of the type | `int` |
| `hasCategory($category, bool $includeDescendants = false)` | Is in the category (or below it) | `bool` |
| `hasAnyCategories($categories, bool $includeDescendants = false)` | Is in at least one | `bool` |
| `hasAllCategories($categories, bool $includeDescendants = false)` | Is in every one | `bool` |
| `reorderCategories($categories)` | Put these categories first, in this order | `void` |
| `primaryCategory()` | The primary category | `?Category` |
| `setPrimaryCategory($category)` | Set (attaching it) or clear (`null`) the primary category | `?Category` |

Scopes: `withAnyCategories`, `withAllCategories`, `withoutCategories` (`$categories, bool $includeDescendants = false`), `withoutAnyCategories(?string $type = Category::ANY_TYPE)` and `withCategoriesCount(?string $type = Category::ANY_TYPE)`. See [Querying](#querying).

### Category

| Member | Description |
| --- | --- |
| `ANY_TYPE` | `'*'`: every type |
| `NAME_LENGTH` | `255`: the longest name |
| `parent()` / `children()` | The parent, and the categories right below in position order |
| `ancestors()` / `descendants()` | Every category above (root first) / below (nearest first), from the closure table; the pivot has `depth` |
| `categorizables()` | The links to models |
| `models(string $class)` | The models of a class in the category |
| `moveTo(Category\|int\|string\|null $parent, ?int $position = null)` | Move with the subtree under a parent model or key (`null` for a root), optionally to a position; returns the category |
| `subtree()` | Load everything below in one query (`children` at every level); returns the category |
| `isDescendantOf(Category $other)` | Whether the category is below the other one |
| `scopeOfType(?string $type)`, `scopeRoots()`, `scopeOrdered()` | Query scopes |
| `Category::tree(?string $type = ANY_TYPE)` | The roots of a type, `children` loaded at every level |
| `Category::reorder($categories)` | Renumber siblings in the order given |
| `Category::withoutCategoryEvents(callable $callback)` | Run the callback without package events |
| `Category::findBySlug($slug)`, `whereSlug($slug)` | From Laravel Sluggable |

`save()` and `delete()` keep the closure table, positions and links in step; see [The Category Tree](#category-tree) and [Deleting Categories](#deleting-categories).

### Categorizable

The pivot of `categorizables`: `category_id`, `categorizable_type`, `categorizable_id`, `position`, `is_primary` (read as a `bool`), timestamps, and the `category()` and `categorizable()` relations.

### Exceptions

| Exception | When |
| --- | --- |
| `Exceptions\CategoryTreeException` | A cycle, a parent of another type, a missing parent, siblings that aren't, or children under `restrict` |
| `Exceptions\RetryableWriteException` | A lost race inside your own transaction: retry the transaction |
| `InvalidArgumentException` | An invalid category, key, name, type, position or model |
| `Illuminate\Database\Eloquent\ModelNotFoundException` | A key with no category in attach, sync or `setPrimaryCategory()` |
| `LogicException` | A change to the type of a saved category |
| `UnexpectedValueException` | An invalid configuration value |

Messages are in English and Arabic, under the `categories::messages` translation namespace, and follow the application's locale.
