## Upgrade Guide

### From pharaonic/laravel-categorizable

`pharaonic/laravel-categories` replaces `pharaonic/laravel-categorizable`. It has its own tables and imports nothing. Its migrations refuse to run over the old `categories` and `categorizables` tables, so you move the old tables aside, migrate, and copy your data. Try the steps on a copy of your database first.

#### What changes

| laravel-categorizable | laravel-categories |
| --- | --- |
| `Pharaonic\Laravel\Categorizable\Traits\Categorizable` | `Pharaonic\Laravel\Categories\Concerns\HasCategories` |
| `Pharaonic\Laravel\Categorizable\Models\Category` | `Pharaonic\Laravel\Categories\Models\Category` |
| `title` (always translated) | `name` column; translated through a [custom model](#custom-and-translated-models) |
| A category under another by attaching it to it | `parent_id` and the closure table |
| `$model->categorize($a, $b)` | `$model->attachCategories([$a, $b])` |
| `$model->decategorize($a)` | `$model->detachCategories([$a])` |
| `$model->syncCategories($a, $b)` (returns the model) | `$model->syncCategories([$a, $b])` (returns `attached` and `detached`) |
| `$model->categories('product')` | `$model->categoriesOfType('product')` |
| `$model->category` (the first category) | `$model->primaryCategory()`, chosen with `setPrimaryCategory()` |
| `$category->children` | `$category->children` (by `parent_id`), plus `ancestors` and `descendants` |
| The `children` config and `$category->products` | `$category->models(Product::class)` |
| `config/Pharaonic/categorizable.php` | `config/pharaonic/categories.php` |

Category keys stay integers, and categorized models are linked by morph class as before.

#### 1. Swap the packages

```bash title="Terminal" no-line-numbers
composer remove pharaonic/laravel-categorizable
composer require pharaonic/laravel-categories pharaonic/laravel-translatable
```

Keep `pharaonic/laravel-translatable` only if you want translated names (step 5).

#### 2. Move the old tables aside

```php title="database/migrations/2026_01_01_000000_rename_legacy_category_tables.php"
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

class RenameLegacyCategoryTables extends Migration
{
    public function up(): void
    {
        Schema::rename('categorizables', 'legacy_categorizables');
        Schema::rename('category_translations', 'legacy_category_translations');
        Schema::rename('categories', 'legacy_categories');
    }

    public function down(): void
    {
        Schema::rename('legacy_categories', 'categories');
        Schema::rename('legacy_category_translations', 'category_translations');
        Schema::rename('legacy_categorizables', 'categorizables');
    }
}
```

Run it alone, then the package migrations:

```bash title="Terminal" no-line-numbers
php artisan migrate --path=database/migrations/2026_01_01_000000_rename_legacy_category_tables.php
php artisan migrate
```

#### 3. Copy the categories, the hierarchy and the links

The old package put a category under another by attaching it to it: those are the `legacy_categorizables` rows whose type is the old `Category` class. Their `category_id` is the parent. The script creates every category after its parent, keeps the old type of each root (`null` stays untyped; a child takes its parent's type), takes the title in the application's locale (or the first one) as the name, and then attaches the models:

```php title="routes/console.php"
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Models\Category;

Artisan::command('categories:import-legacy', function () {
    $legacyClass = 'Pharaonic\Laravel\Categorizable\Models\Category';
    $legacyTypes = array_merge([$legacyClass], array_keys(Relation::morphMap(), $legacyClass, true));
    $locale = config('app.locale');

    $rows = DB::table('legacy_categories')->orderBy('id')->get()->keyBy('id');
    $parents = DB::table('legacy_categorizables')->whereIn('categorizable_type', $legacyTypes)
        ->orderBy('id')->pluck('category_id', 'categorizable_id');   // child => parent (the last one when several)
    $translations = DB::table('legacy_category_translations')->orderBy('id')->get()->groupBy('category_id');

    $created = [];   // old id => new category

    $create = function (int $id, array $path = []) use (&$create, &$created, $rows, $parents, $translations, $locale): Category {
        if (isset($created[$id])) {
            return $created[$id];
        }

        $parentId = $parents[$id] ?? null;
        $parent = $parentId !== null && isset($rows[$parentId]) && ! in_array($parentId, $path, true)
            ? $create((int) $parentId, array_merge($path, [$id]))
            : null;

        $texts = $translations->get($id, collect());
        $text = $texts->firstWhere('locale', $locale) ?? $texts->first();

        $attributes = [
            'name' => $text->title ?? 'Category '.$id,
            'description' => $text->description ?? null,
            'parent_id' => $parent ? $parent->id : null,
        ];

        if ($parent === null) {
            $attributes['type'] = $rows[$id]->type;   // a child takes its parent's type
        }

        return $created[$id] = Category::create($attributes);
    };

    Category::withoutCategoryEvents(function () use ($rows, $create, &$created, $legacyTypes) {
        DB::transaction(function () use ($rows, $create, &$created, $legacyTypes) {
            foreach ($rows->keys() as $id) {
                $create((int) $id);
            }

            $links = DB::table('legacy_categorizables')->whereNotIn('categorizable_type', $legacyTypes)
                ->orderBy('id')->get()->groupBy(function ($link) {
                    return $link->categorizable_type.'|'.$link->categorizable_id;
                });

            foreach ($links as $group) {
                $first = $group->first();
                $class = Relation::getMorphedModel($first->categorizable_type) ?? $first->categorizable_type;
                $model = $class::find($first->categorizable_id);

                $categories = $group->filter(function ($link) use ($created) {
                    return isset($created[$link->category_id]);   // the old table had no foreign key
                })->map(function ($link) use ($created) {
                    return $created[$link->category_id];
                })->values()->all();

                if ($model !== null && $categories !== []) {
                    $model->attachCategories($categories);
                }
            }
        });
    });

    $this->info(count($created).' categories imported.');
});
```

```bash title="Terminal" no-line-numbers
php artisan categories:import-legacy
```

:::warning Before you run it
- A tree lives within one type, so a child of another type than its parent gets its parent's type. Check `legacy_categories.type` first if your old children had types of their own.
- The old package allowed a category under several parents. The script keeps the last one.
- Every categorized model class needs the `HasCategories` trait.
- New slugs come from the names, so they can differ from the old translated slugs: redirect the old URLs if you used them.
:::

#### 4. Choose primary categories

The old `category` relation was the first linked category. To keep that meaning, set it as the primary category:

```php title="Example"
Product::query()->with('categories')->each(function (Product $product) {
    if ($product->primaryCategory() === null && $product->categories->isNotEmpty()) {
        $product->setPrimaryCategory($product->categories->first());
    }
});
```

#### 5. Translated names (optional)

Set up the [translated category model](#custom-and-translated-models), then copy the other locales from `legacy_category_translations` into its translations table. Use `setTranslation('name', $locale, $title)` and `setTranslation('description', $locale, $description)` on each imported category, then `save()`.

#### 6. Update the code and drop the old tables

Replace the old trait and calls with the names in the table above. Once the application works on the new tables, drop `legacy_categorizables`, `legacy_category_translations` and `legacy_categories` with a migration of your own.

### Within the 12.x line

This is the first release of the 12.x line. It has the same API and behavior as 11.0.0, so no upgrade steps are needed.
