## Configuration

Every option lives under `pharaonic.categories`. Publish the file to change one:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=categories-config
```

| Key | Default | What it does |
| --- | --- | --- |
| `connection` | `null` | The connection of the three tables. `null` uses the default connection. |
| `models.category` | `Models\Category` | The category model the package reads, writes and returns. It must extend the package model. |
| `models.categorizable` | `Models\Categorizable` | The pivot model of `categorizables`. It must extend the package model. |
| `tables.categories` | `categories` | The categories table name. |
| `tables.category_closure` | `category_closure` | The closure table name. |
| `tables.categorizables` | `categorizables` | The links table name. |
| `category_key_type` | `integer` | The key of categories: `integer`, `uuid` or `ulid`. Read by the migrations. |
| `key_type` | `integer` | The key of the categorized models: `integer`, `uuid`, `ulid` or `string`. Read by the migrations. |
| `events` | `true` | Dispatch the package [events](#events). |
| `slug` | `['on_update' => false]` | Laravel Sluggable options for the slug: `separator`, `on_update`, `max_length`, `ascii_only`, `ascii_lang`. Unset options come from `pharaonic.sluggable`. |
| `children_on_delete` | `restrict` | What deleting a category with children does: `restrict`, `cascade` or `reparent`. See [Deleting Categories](#deleting-categories). |
| `cleanup_on_soft_delete` | `false` | Detach a model's categories when it is soft deleted. |
| `cleanup_on_force_delete` | `true` | Detach a model's categories when it is force deleted, or deleted without `SoftDeletes`. |

:::warning Choose tables and key types first
The migrations read `tables`, `category_key_type` and `key_type` when they run. Changing them afterwards renames or converts nothing: write your own migration for that.
:::

An invalid value, such as `'children_on_delete' => 'delete'`, raises an `UnexpectedValueException` that names the setting when the package reads it.

The configuration holds only plain values, so `php artisan config:cache` works.
