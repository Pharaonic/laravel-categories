## Querying

`HasCategories` adds query scopes to the model. Each takes categories the same way as the write methods. With `true` as the last argument, a category also matches every category below it, through the closure table.

```php title="Example"
Product::withAnyCategories([$phones, $laptops])->get();   // in at least one
Product::withAllCategories([$phones, $sale])->get();      // in every one
Product::withoutCategories([$refurbished])->get();        // in none of them
Product::withAnyCategories([$electronics], true)->get();  // in Electronics or anything below it
Product::withAllCategories([$electronics, $sale], true)->get();
Product::withoutCategories([$electronics], true)->get();
```

| Scope | Matches models |
| --- | --- |
| `withAnyCategories($categories, $includeDescendants = false)` | In at least one of the categories; none for an empty list |
| `withAllCategories($categories, $includeDescendants = false)` | In every one of the categories; all for an empty list |
| `withoutCategories($categories, $includeDescendants = false)` | In none of the categories; all for an empty list |
| `withoutAnyCategories($type = Category::ANY_TYPE)` | With no category (of the type) |
| `withCategoriesCount($type = Category::ANY_TYPE)` | All, with a `categories_count` column |

```php title="Example"
Product::withoutAnyCategories('product')->get();   // no product category yet
Product::withCategoriesCount('product')->orderByDesc('categories_count')->get();
```

### Counting per category

```php title="Example"
$phones->models(Product::class)->count();
$phones->categorizables()->count();   // links to models of every class

$electronics->descendants()->withCount('categorizables')->get();
```

### Menus and breadcrumbs

```php title="Example"
$menu = Category::tree('product');   // one query for the whole menu

$category = $product->primaryCategory();
$breadcrumb = $category === null ? [] : $category->ancestors->concat([$category]);  // Electronics, Phones
```

:::tip Eager loading
Load the categories with their breadcrumbs in two extra queries, whatever the depth: `Product::with('categories.ancestors')->get()`.
:::
