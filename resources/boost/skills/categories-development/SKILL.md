---
name: categories-development
description: Categorize Eloquent models with pharaonic/laravel-categories, covering the HasCategories trait, typed category trees on a closure table, creating, moving, ordering and deleting categories, primary categories, query scopes that include descendants, events, the categories:repair command, custom and translated category models, key types and testing. Use when adding categories to models, building category menus, breadcrumbs or category pages, filtering or counting models by category, moving or reordering categories, or testing code that categorizes.
---

# Laravel Categories Development

## When to use this skill

Use this skill when a model gets categories (products, posts, courses), when building a category menu, breadcrumbs or a category page, when filtering or counting models by category or by a whole branch, when moving, reordering or deleting categories, or when testing code that categorizes.

## Setup

- `composer require pharaonic/laravel-categories`, then `php artisan migrate`: the provider is auto-discovered and the migrations create the `categories`, `category_closure` and `categorizables` tables. They refuse to run over existing tables of those names.
- `php artisan vendor:publish --tag=categories-config` creates `config/pharaonic/categories.php`; `--tag=categories-migrations` and `--tag=categories-translations` copy the migrations and the English and Arabic messages (namespace `categories`).
- Set `tables`, `category_key_type` and `key_type` before migrating: the migrations read them, and changing them later does not change the tables.

```php
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Concerns\HasCategories;

class Product extends Model
{
    use HasCategories;
}
```

## Configuration

| Key | Default | Meaning |
| --- | --- | --- |
| `pharaonic.categories.connection` | `null` | Connection of the three tables; the categorized models' tables must be in the same database. |
| `pharaonic.categories.models` | package models | `category`, `categorizable`: the package model or a subclass. |
| `pharaonic.categories.tables` | `categories`, `category_closure`, `categorizables` | Table names, read by the migrations. |
| `pharaonic.categories.category_key_type` | `integer` | `integer`, `uuid` or `ulid` keys for categories. |
| `pharaonic.categories.key_type` | `integer` | Key of the categorized models: `integer`, `uuid`, `ulid` or `string`. |
| `pharaonic.categories.events` | `true` | Dispatch the package events. |
| `pharaonic.categories.slug` | `on_update => false` | Laravel Sluggable options for the `slug` column. |
| `pharaonic.categories.children_on_delete` | `restrict` | Deleting a category with children: `restrict`, `cascade` or `reparent`. |
| `pharaonic.categories.cleanup_on_soft_delete` | `false` | Detach the categories when a model is soft deleted. |
| `pharaonic.categories.cleanup_on_force_delete` | `true` | Detach the categories on a force delete or a delete without SoftDeletes. |

An invalid value throws `UnexpectedValueException` naming the setting.

## Categories and the tree

```php
use Pharaonic\Laravel\Categories\Models\Category;

$electronics = Category::create(['name' => 'Electronics', 'type' => 'product', 'description' => '...']);
$phones = Category::create(['name' => 'Phones', 'parent_id' => $electronics->id]); // type "product" from its parent

$phones->parent;                 // Electronics
$electronics->children;          // right below, in position order
$phones->ancestors;              // every category above, root first (pivot: depth)
$electronics->descendants;       // every category below, nearest first (pivot: depth)
$phones->isDescendantOf($electronics); // true

$phones->moveTo($mobile);        // with its subtree; a model, a key, or null for a root
$phones->moveTo($mobile, 1);     // first among its new siblings (positions start at 1)
Category::reorder([$tablets, $phones]); // siblings, in this order

Category::tree('product');       // the roots of the type, children loaded at every level
$electronics->subtree();         // everything below in one query; returns $electronics
Category::ofType('product')->roots()->ordered()->get();
Category::findBySlug('phones');  // from Laravel Sluggable; also whereSlug()
```

- A cycle, a parent of another type or a missing parent throws `CategoryTreeException`.
- Changing the `type` of a saved category throws `LogicException`, and a move under a parent of another type throws `CategoryTreeException`: a tree stays within one type.
- Deleting follows `children_on_delete`: `restrict` throws `CategoryTreeException` while children exist, `cascade` deletes the whole subtree, `reparent` moves the children to the deleted category's parent.

## Categorizing a model

`$categories` is a `Category` model, an integer key (or a string of digits), a UUID or ULID key, or an array or collection of these. Names are refused.

```php
$product->attachCategory($phones);                 // Category
$product->attachCategories([$phones, 12]);         // Collection of the categories given, after the others
$product->detachCategory($phones);                 // bool: whether the product had it
$product->detachCategories([$phones, 999]);        // int: how many; missing keys are ignored
$product->syncCategories([$phones, $laptops]);     // ['attached' => Collection, 'detached' => Collection]
$product->syncCategories([$phones], 'product');    // only within the type; others stay
$product->clearCategories('product');              // int
$product->reorderCategories([$laptops, $phones]);  // these first, the rest after them

$product->categories;                              // in the product's order, pivot: position, is_primary
$product->categoriesOfType('product');             // from the loaded relation
$product->hasCategory($electronics);               // linked to it directly
$product->hasCategory($electronics, true);         // or to a category below it
$product->hasAnyCategories([$a, $b], true);
$product->hasAllCategories([$a, $b]);

$product->setPrimaryCategory($phones);             // attaches it when needed
$product->primaryCategory();                       // ?Category
$product->setPrimaryCategory(null);                // clears it

$phones->models(Product::class)->get();            // the products directly in Phones
```

Attach, sync and `setPrimaryCategory()` throw `ModelNotFoundException` for a missing key, and nothing is written. An unsaved model or category throws `InvalidArgumentException`.

## Querying

```php
Product::withAnyCategories([$electronics], true)->get(); // in Electronics or anywhere below
Product::withAllCategories([$phones, $sale])->get();
Product::withoutCategories([$archived])->get();
Product::withoutAnyCategories('product')->get();        // no category of the type
Product::withCategoriesCount()->get();                  // categories_count
```

The scopes run in SQL; eager load with `with('categories')`.

## Events

Dispatched after the outermost transaction commits on the categories connection, dropped on rollback:

| Event | Properties |
| --- | --- |
| `CategoryCreated` | `category` |
| `CategoryMoved` | `category`, `previousParentKey` |
| `CategoryDeleted` | `category` |
| `CategoriesAttached` / `CategoriesDetached` | `model`, `categories` |
| `CategoriesSynced` | `model`, `attached`, `detached` |
| `PrimaryCategoryChanged` | `model`, `category`, `previous` |

They live in `Pharaonic\Laravel\Categories\Events`. Turn them off with `pharaonic.categories.events` or `Category::withoutCategoryEvents(fn () => ...)`.

## Custom and translated models

Extend `Pharaonic\Laravel\Categories\Models\Category` and set `pharaonic.categories.models.category`. With `pharaonic/laravel-translatable`, use its `Translatable` trait on that model with `protected $translatables = ['name', 'description'];`; the package keeps the `name` column filled, so slugs, ordering and `tree()` keep working.

## Repairs

`php artisan categories:repair` reports closure rows that disagree with `parent_id` and links of missing models; `--apply` fixes them. Run it after changing categories with raw SQL or mass updates.

## Pitfalls

- Never pass a category name where a category is expected; look it up first.
- Never write `parent_id` with a mass update or the closure table by hand; use `moveTo()`, or run `categories:repair --apply` afterwards.
- Inside your own transaction a lost race throws `RetryableWriteException`; retry the transaction. Outside one, the package retries itself.
- `children` and `tree()` order siblings by position; use `Category::reorder()` instead of writing `position`.

## Testing

`RefreshDatabase` works: the events still dispatch inside its transaction. Fake them with `Event::fake([CategoriesAttached::class])` and assert on the event properties. Create trees in a test with `Category::create(['name' => ..., 'parent_id' => ...])`, and assert breadcrumbs with `$category->ancestors->pluck('name')`.
