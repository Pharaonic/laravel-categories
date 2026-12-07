## Custom and Translated Models

### A custom category model

Extend the package model and name your class in the configuration. The package then creates, reads and returns your class everywhere: relations, `Category::tree()`, the trait's methods and the events.

```php title="app/Models/Category.php"
<?php

namespace App\Models;

use Pharaonic\Laravel\Categories\Models\Category as BaseCategory;

class Category extends BaseCategory
{
    public function url(): string
    {
        return url('categories/'.$this->slug);
    }
}
```

```php title="config/pharaonic/categories.php"
'models' => [
    'category' => \App\Models\Category::class,
    'categorizable' => \Pharaonic\Laravel\Categories\Models\Categorizable::class,
],
```

A class that doesn't extend the package model is refused when the package reads the setting. The `categorizable` model works the same way, as a subclass of `Models\Categorizable`.

### Translated names and descriptions

Install Laravel Translatable and use it in your category model. `name` and `description` become translated fields; the package keeps the `name` column filled, so slugs, ordering and `tree()` keep working.

```bash title="Terminal" no-line-numbers
composer require pharaonic/laravel-translatable
```

- ===Model

  ```php title="app/Models/Category.php"
  <?php

  namespace App\Models;

  use Pharaonic\Laravel\Categories\Models\Category as BaseCategory;
  use Pharaonic\Laravel\Translatable\Translatable;

  class Category extends BaseCategory
  {
      use Translatable;

      protected $translatables = ['name', 'description'];
  }
  ```

- ===Translation Model

  ```php title="app/Models/CategoryTranslation.php"
  <?php

  namespace App\Models;

  use Illuminate\Database\Eloquent\Model;

  class CategoryTranslation extends Model
  {
      public $timestamps = false;

      protected $guarded = [];
  }
  ```

- ===Migration

  ```php title="database/migrations/2026_01_01_000000_create_category_translations_table.php"
  <?php

  use Illuminate\Database\Migrations\Migration;
  use Illuminate\Database\Schema\Blueprint;
  use Illuminate\Support\Facades\Schema;

  class CreateCategoryTranslationsTable extends Migration
  {
      public function up(): void
      {
          Schema::create('category_translations', function (Blueprint $table) {
              $table->bigIncrements('id');
              $table->unsignedBigInteger('category_id');  // uuid() or char(26) for UUID or ULID category keys
              $table->string('locale', 16);
              $table->string('name')->nullable();
              $table->text('description')->nullable();
              $table->unique(['category_id', 'locale']);
              $table->foreign('category_id')->references('id')->on('categories')->onDelete('cascade');
          });
      }

      public function down(): void
      {
          Schema::dropIfExists('category_translations');
      }
  }
  ```

- ===Config

  ```php title="config/pharaonic/categories.php"
  'models' => [
      'category' => \App\Models\Category::class,
      'categorizable' => \Pharaonic\Laravel\Categories\Models\Categorizable::class,
  ],
  ```

Translatable finds `App\Models\CategoryTranslation`, the `category_translations` table and the `category_id` column from the class name; override `getTranslatableModel()`, `getTranslatableTable()` and `getTranslatableField()` to use others. The translation model can live in any namespace:

```php title="app/Models/Category.php"
use App\Models\Translations\CategoryTranslation;

class Category extends BaseCategory
{
    use Translatable;

    protected $translatables = ['name', 'description'];

    public function getTranslatableModel()
    {
        return CategoryTranslation::class;
    }
}
```

```php title="Example"
use App\Models\Category;

$phones = new Category;
$phones->setTranslation('name', 'en', 'Phones');
$phones->setTranslation('name', 'ar', 'هواتف');
$phones->save();

$phones->slug;                       // "phones"
$phones->getTranslation('name', 'ar');  // "هواتف"

app()->setLocale('ar');
$phones->name;                       // "هواتف"
```

The `name` column holds the name in the locale current when the category is saved, or its first translation. The package never requires Translatable: without it, `name` and `description` are plain columns.
