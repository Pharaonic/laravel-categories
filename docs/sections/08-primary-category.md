## Primary Category

A model can have one primary category among its categories: the one for its URL, its breadcrumb or its main listing.

```php title="Example"
$product->setPrimaryCategory($phones);   // attaches Phones if needed, and returns it
$product->primaryCategory();             // Phones, or null
$product->setPrimaryCategory(null);      // no primary category; the categories stay
```

- Setting a primary category clears the previous one in the same transaction, under the model's row lock.
- The database allows only one: `is_primary` is stored as `true` or `NULL`, under a unique index on the model and the flag.
- Detaching the primary category leaves the model without one; `syncCategories()` keeps it when the category stays.
- `primaryCategory()` reads the loaded `categories` relation when there is one, without a query.

```php title="Example"
$products = Product::with('categories')->get();

foreach ($products as $product) {
    $product->primaryCategory()?->name;   // no extra query
}
```

`PrimaryCategoryChanged` is dispatched with the model, the new category and the previous one.
