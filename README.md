<p align="center"><a href="https://pharaonic.dev/packages/laravel/categories" target="_blank"><img src="https://raw.githubusercontent.com/Pharaonic/laravel-categories/develop/docs/cover.webp"></a></p>

<p align="center">
  <a href="https://php.net" target="_blank"><img src="https://img.shields.io/static/v1?label=PHP&message=8.3%20|%208.4%20|%208.5%20|%208.6&color=blue&style=flat-square" alt="PHP Version : 8.3 | 8.4 | 8.5 | 8.6"></a>
  <a href="https://laravel.com" target="_blank"><img src="https://img.shields.io/static/v1?label=Laravel&message=13.x&color=F05340&style=flat-square" alt="Laravel Version : 13.x"></a>
  <img src="https://img.shields.io/static/v1?label=License&message=MIT&color=brightgreen&style=flat-square" alt="License">
  <img src="https://github.com/Pharaonic/laravel-categories/actions/workflows/build.yml/badge.svg?branch=13.x" alt="Build">
  <a href="https://pharaonic.dev/packages/laravel/categories#ai-ready" target="_blank"><img src="https://img.shields.io/static/v1?label=AI%20Ready&message=Laravel%20Boost&color=8B5CF6&style=flat-square" alt="AI Ready: Laravel Boost"></a>
  <br>
  <a href="https://packagist.org/packages/Pharaonic/laravel-categories" target="_blank"><img src="https://img.shields.io/static/v1?label=Packagist&message=pharaonic/laravel-categories&color=blue&logo=packagist&logoColor=white" alt="Source"></a>
  <a href="https://packagist.org/packages/pharaonic/laravel-categories" target="_blank"><img src="https://poser.pugx.org/pharaonic/laravel-categories/v" alt="Packagist Version"></a>
  <a href="https://packagist.org/packages/pharaonic/laravel-categories" target="_blank"><img src="https://poser.pugx.org/pharaonic/laravel-categories/downloads" alt="Packagist Downloads"></a>
</p>

<h3 align="center">Hierarchical categories for any Eloquent model: a closure-table tree, ordering and a primary category, kept consistent by the database.</h3>
<br>

## Installation

```bash
composer require pharaonic/laravel-categories
php artisan migrate
```

The service provider is registered automatically, and `migrate` creates the `categories`, `category_closure` and `categorizables` tables. Publish the configuration to rename the tables, change the key types, or choose what deleting a category with children does:

```bash
php artisan vendor:publish --tag=categories-config
```

## Usage

```php
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Concerns\HasCategories;

class Product extends Model
{
    use HasCategories;
}
```

```php
use Pharaonic\Laravel\Categories\Models\Category;

$electronics = Category::create(['name' => 'Electronics', 'type' => 'product']);
$phones = Category::create(['name' => 'Phones', 'parent_id' => $electronics->id]); // type inherited

$product->attachCategories([$phones]);
$product->setPrimaryCategory($phones);          // one primary category per model
$product->hasCategory($electronics, true);     // true: Phones is below Electronics

Product::withAnyCategories([$electronics], true)->get();
$phones->ancestors;                            // breadcrumbs: Electronics
Category::tree('product');                     // the whole tree, in one query
```

## Documentation

Full documentation: [Laravel Categories Documentation](https://pharaonic.dev/packages/laravel/categories).

## Support & Security

See [SUPPORT.md](SUPPORT.md) and [SECURITY.md](SECURITY.md). Contributions are welcome; see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT. See [LICENSE](LICENSE).
