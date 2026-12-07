## Key Types and Morph Maps

Two settings decide the key columns. Choose them before running the migrations.

### Category keys

`category_key_type` is the primary key of `categories`: `integer` (default, auto-increment), `uuid` or `ulid`. The package generates the keys itself: time-ordered UUIDs (version 7) or ULIDs.

```php title="config/pharaonic/categories.php"
'category_key_type' => 'uuid',
```

A key is then a UUID or ULID string, in any case: `$product->attachCategory('0193A1F2-...')` works like the lowercase form. Integers are refused.

### Categorized model keys

`key_type` is the key of the categorized models, as `categorizables.categorizable_id` stores it:

| `key_type` | For models with |
| --- | --- |
| `integer` (default) | Integer keys |
| `uuid` | UUID keys |
| `ulid` | ULID keys |
| `string` | Any key up to 64 characters, or models with different key types |

A model whose key doesn't fit the type is refused with `InvalidArgumentException`.

### Morph maps

`categorizable_type` stores the model's morph class, up to 191 characters. Register short aliases so renaming a class doesn't break the links:

```php title="app/Providers/AppServiceProvider.php"
use Illuminate\Database\Eloquent\Relations\Relation;

Relation::morphMap([
    'product' => \App\Models\Product::class,
]);
```

Register the map before the first category is attached: existing rows keep the class name they were stored with.
