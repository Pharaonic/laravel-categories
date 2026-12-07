## Laravel Categories (pharaonic/laravel-categories)

Hierarchical categories for Eloquent models: typed trees on a closure table, ordered siblings, per-model order and one primary category per model, with the database keeping the tree free of cycles and orphans. The `categories-development` skill holds the full API, events and testing; it is a Boost 2 addition, and Boost 1, the release for Laravel 10, installs this guideline only.

### Conventions

- `Pharaonic\Laravel\Categories\Concerns\HasCategories` goes on any model that is categorized. Categories are given as `Category` models or keys, alone or in an array or collection, never as names: look one up with `Category::findBySlug()` first.
- A category has a type or none (`null`); a child takes its parent's type, and a saved category's type never changes. Reads, `syncCategories()`, `clearCategories()` and the counting scopes default to every type (`Category::ANY_TYPE`).
- Build the tree with `parent_id` on create and `moveTo()` afterwards; never change `parent_id` with a mass update or write the closure table directly. Read it with `ancestors`, `descendants`, `Category::tree($type)` and `$category->subtree()`, each one query.
- Attach, sync and `setPrimaryCategory()` refuse a missing key (`ModelNotFoundException`); detach and the checks ignore it.
- Deleting a category with children follows `pharaonic.categories.children_on_delete`: `restrict` (throws `CategoryTreeException`), `cascade` or `reparent`.
- Events are dispatched after the outermost transaction commits and dropped on rollback. Turn them off with `pharaonic.categories.events` or `Category::withoutCategoryEvents(fn () => ...)`.

### Main features

@verbatim
<code-snippet name="Build a tree and categorize a model" lang="php">
use Pharaonic\Laravel\Categories\Concerns\HasCategories;
use Pharaonic\Laravel\Categories\Models\Category;

class Product extends Model { use HasCategories; }

$electronics = Category::create(['name' => 'Electronics', 'type' => 'product']);
$phones = Category::create(['name' => 'Phones', 'parent_id' => $electronics->id]);

$product->attachCategories([$phones, $electronics->id]);
$product->setPrimaryCategory($phones);
$product->syncCategories([$phones], 'product');   // ['attached' => ..., 'detached' => ...]
$product->hasCategory($electronics, true);         // true: Phones is below Electronics
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Read the tree and query by category" lang="php">
use Pharaonic\Laravel\Categories\Models\Category;

$phones->ancestors;                       // breadcrumbs, root first
$menu = Category::tree('product');        // roots with children at every level
$phones->moveTo($mobile, 1);              // with its subtree, first among siblings

Product::withAnyCategories([$electronics], true)->with('categories')->paginate();
Product::withCategoriesCount('product')->get();
</code-snippet>
@endverbatim
