## Installation

Install the package with Composer and run the migrations.

### Requirements

- PHP 8.0 or 8.1
- Laravel 8.x (8.75 or later)
- `pharaonic/laravel-sluggable` (installed with the package) for category slugs
- Optional: `pharaonic/laravel-translatable` to translate category names and descriptions

### Composer Installation

```bash title="Terminal" no-line-numbers
composer require pharaonic/laravel-categories
```

The service provider is registered automatically.

### Run Migrations

Choose the [key types](#key-types-and-morph-maps) before this step if your models or categories don't use integer keys: the migrations read them.

```bash title="Terminal" no-line-numbers
php artisan migrate
```

The migrations create three tables:

| Table | Holds |
| --- | --- |
| `categories` | One row per category: type, parent, position among its siblings, name, unique slug and description |
| `category_closure` | One row per category and each of its ancestors (itself included) with their distance |
| `categorizables` | One row per categorized model and category, with the model's order and the primary flag |

:::warning Existing tables
Each migration refuses to run when its table already exists. `pharaonic/laravel-categorizable` and many applications already have `categories` and `categorizables` tables: rename them first (see the [Upgrade Guide](#upgrade-guide)), or set other table names in the configuration.
:::

### Publish Files

Publish only what you need to change:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=categories-config
php artisan vendor:publish --tag=categories-migrations
php artisan vendor:publish --tag=categories-translations
```

The configuration is published to `config/pharaonic/categories.php`, and the translations to `resources/lang/vendor/categories`. The `laravel-categories` tag publishes all three.

:::success Installation Complete
Add `HasCategories` to a model and start building your tree.
:::
