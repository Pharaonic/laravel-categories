## Examples

### Shop navigation and breadcrumbs

- ===Controller

  ```php title="app/Http/Controllers/CategoryController.php"
  <?php

  namespace App\Http\Controllers;

  use App\Models\Product;
  use Pharaonic\Laravel\Categories\Models\Category;

  class CategoryController extends Controller
  {
      public function show(string $slug)
      {
          $category = Category::whereSlug($slug)->firstOrFail();

          return view('categories.show', [
              'category' => $category,
              'breadcrumb' => $category->ancestors->concat([$category]),
              'menu' => Category::tree('product'),
              'products' => Product::withAnyCategories([$category], true)->latest()->paginate(24),
          ]);
      }
  }
  ```

- ===Blade View

  ```blade title="resources/views/categories/show.blade.php"
  <nav>
      @foreach ($breadcrumb as $crumb)
          <a href="{{ url('categories/'.$crumb->slug) }}">{{ $crumb->name }}</a>
      @endforeach
  </nav>

  @include('categories.menu', ['categories' => $menu])

  @foreach ($products as $product)
      @include('products.card', ['product' => $product])
  @endforeach
  ```

- ===Menu Partial

  ```blade title="resources/views/categories/menu.blade.php"
  <ul>
      @foreach ($categories as $category)
          <li>
              <a href="{{ url('categories/'.$category->slug) }}">{{ $category->name }}</a>
              @if ($category->children->isNotEmpty())
                  @include('categories.menu', ['categories' => $category->children])
              @endif
          </li>
      @endforeach
  </ul>
  ```

- ===Route

  ```php title="routes/web.php"
  use App\Http\Controllers\CategoryController;

  Route::get('categories/{slug}', [CategoryController::class, 'show']);
  ```

### Saving a product form

```php title="app/Http/Controllers/ProductController.php"
public function update(Request $request, Product $product)
{
    $data = $request->validate([
        'categories' => ['array'],
        'categories.*' => ['integer'],
        'primary_category' => ['nullable', 'integer'],
    ]);

    DB::transaction(function () use ($product, $data) {
        $product->syncCategories($data['categories'] ?? [], 'product');
        $product->setPrimaryCategory($data['primary_category'] ?? null);
    });

    return back();
}
```

A key with no category throws `ModelNotFoundException`, which Laravel turns into a 404. `setPrimaryCategory()` attaches the primary category when it isn't among the others.

### Blog sections with a separate tree

```php title="Example"
$news = Category::create(['name' => 'News', 'type' => 'post']);
$sport = Category::create(['name' => 'Sport', 'parent_id' => $news->id]);
$football = Category::create(['name' => 'Football', 'parent_id' => $sport->id]);

$post->attachCategories([$football]);

Post::withAnyCategories([$sport], true)->count();   // posts anywhere under Sport
$post->categoriesOfType('post');                    // only the blog categories
Category::tree('post');                             // the blog menu, separate from the shop
```

### Reorganizing a catalog

```php title="Example"
// Merge "Mobiles" into "Phones": move its children and products over, then delete it.
foreach ($mobiles->children as $child) {
    $child->moveTo($phones);
}

foreach ($mobiles->models(Product::class)->get() as $product) {
    $product->attachCategory($phones);
}

$mobiles->delete();
```

### Invalidating a cached menu

```php title="app/Providers/EventServiceProvider.php"
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Categories\Events\CategoryCreated;
use Pharaonic\Laravel\Categories\Events\CategoryDeleted;
use Pharaonic\Laravel\Categories\Events\CategoryMoved;

public function boot()
{
    parent::boot();

    Event::listen([CategoryCreated::class, CategoryMoved::class, CategoryDeleted::class], function () {
        Cache::forget('category-menu');
    });
}
```

Because the events wait for the commit, the next request never rebuilds the menu from rows that were rolled back.
