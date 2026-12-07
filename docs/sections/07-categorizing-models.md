## Categorizing Models

Add `HasCategories` to any Eloquent model. A model can be in any number of categories, of any types, in an order of its own.

### Giving categories

Every method takes a `Category` model or its key, or a list or collection of them:

```php title="Example"
$product->attachCategory($phones);
$product->attachCategories([$phones, $laptops]);
$product->attachCategories(Category::ofType('product')->whereIn('slug', $slugs)->get());
$product->attachCategories([1, 2, '3']);   // keys; a string of digits is an integer key
```

A string is never read as a name or a slug, and a key of the wrong form (`0`, `'01'`, `1.0`, a name) is refused with `InvalidArgumentException`. A key with no category makes `attachCategories()`, `syncCategories()` and `setPrimaryCategory()` refuse the whole write with `ModelNotFoundException`. Detaching it, reads and scopes simply don't match it. The model must be saved first.

### Attach, detach, sync and clear

```php title="Example"
$attached = $product->attachCategories([$phones, $laptops]);  // the categories given, in order
$product->detachCategory($laptops);       // true when the product had it
$product->detachCategories([$a, $b]);     // how many the product lost

$result = $product->syncCategories([$phones, $tablets], 'product');
$result['attached'];   // Tablets
$result['detached'];   // the other product categories

$product->syncCategories([$phones]);      // every type: everything else is detached
$product->clearCategories('product');     // detach the product categories, returns the count
$product->clearCategories();              // detach every category
```

- Attaching a category the model already has changes nothing, and new categories go after the model's others.
- `syncCategories()` and `clearCategories()` work within one type, or every type when it is omitted (`Category::ANY_TYPE`). `null` means untyped categories. With a type, every category given must be of that type (`InvalidArgumentException`).
- Each write runs in a transaction and locks the model's links, so concurrent writes on one model run one after the other.

### Reading

```php title="Example"
$product->categories;                    // ordered by the product's own order
$product->categories->first()->pivot;    // Categorizable: position, is_primary
$product->categoriesOfType('product');   // from the loaded relation
$product->categoriesOfType(null);        // untyped

$product->hasCategory($phones);
$product->hasCategory($electronics, true);             // or any category below it
$product->hasAnyCategories([$phones, $laptops]);       // false for an empty list
$product->hasAllCategories([$phones, $sale], true);    // true for an empty list
```

`hasCategory()` and its siblings read the loaded `categories` relation when there is one and the descendants aren't asked for. Otherwise they run one query.

### Order

Each model keeps its own order of categories, independent of the tree:

```php title="Example"
$product->reorderCategories([$sale, $phones]);   // first Sale, then Phones, then the others
```

### Deleted models

When a model is deleted, its links go with it. A soft delete keeps them, so a restored model keeps its categories. Change this with `cleanup_on_soft_delete` and `cleanup_on_force_delete`:

| Delete | Links removed when |
| --- | --- |
| Soft delete | `cleanup_on_soft_delete` is `true` (default `false`) |
| Force delete, or delete without `SoftDeletes` | `cleanup_on_force_delete` is `true` (default `true`) |

Links removed on soft delete don't come back with `restore()`. Mass deletes fire no model events: run [`categories:repair`](#commands) to remove the links they leave.
