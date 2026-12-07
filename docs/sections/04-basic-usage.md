## Basic Usage

### Prepare a model

```php title="app/Models/Product.php"
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Concerns\HasCategories;

class Product extends Model
{
    use HasCategories;
}
```

### Build a tree

```php title="Example"
use Pharaonic\Laravel\Categories\Models\Category;

$electronics = Category::create(['name' => 'Electronics', 'type' => 'product']);
$phones = Category::create(['name' => 'Phones', 'parent_id' => $electronics->id]);
$laptops = Category::create(['name' => 'Laptops', 'parent_id' => $electronics->id]);

$phones->type;      // "product": a child takes its parent's type
$phones->slug;      // "phones"
$phones->position;  // 1, and Laptops is 2
```

### Categorize a model

```php title="Example"
$product = Product::create(['name' => 'Pixel']);

$product->attachCategories([$phones]);
$product->setPrimaryCategory($phones);

$product->categories;                       // Phones
$product->primaryCategory();                // Phones
$product->hasCategory($electronics);        // false: the product is in Phones
$product->hasCategory($electronics, true);  // true: Phones is below Electronics
```

### Read the tree

```php title="Example"
$phones->parent;       // Electronics
$phones->ancestors;    // breadcrumbs, the root first: Electronics
$electronics->children;     // Phones, Laptops, in position order
$electronics->descendants;  // every category below, the nearest first

$menu = Category::tree('product');  // the roots, each with ->children loaded all the way down
```

### Query models

```php title="Example"
Product::withAnyCategories([$electronics], true)->get();  // in Electronics or below
Product::withoutAnyCategories()->get();                   // not categorized at all
Product::withCategoriesCount()->get();                    // adds categories_count
```

:::tip Categories by key
Every method that takes categories also takes keys, and lists of models, keys and collections: `$product->attachCategories([1, 2, '3'])`.
:::
