<?php

declare(strict_types=1);

/*
 * Categorizes models with Laravel Translatable unavailable: its classes
 * cannot be loaded, and its provider is not registered. Prints "ok" or the failure.
 */

use Pharaonic\Laravel\Categories\CategoriesServiceProvider;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Schema;
use Pharaonic\Laravel\Categories\Tests\TestCase;
use Pharaonic\Laravel\Sluggable\SluggableServiceProvider;

$loader = require __DIR__.'/../../vendor/autoload.php';

// Remove the package from the class map and refuse to load it at all.
$loader->setClassMapAuthoritative(false);
$map = $loader->getClassMap();
$blocked = [];

foreach (array_keys($map) as $class) {
    if (strpos($class, 'Pharaonic\\Laravel\\Translatable\\') === 0) {
        $blocked[] = $class;
    }
}

$loader->addClassMap(array_fill_keys($blocked, '/nonexistent'));
$loader->setPsr4('Pharaonic\\Laravel\\Translatable\\', []);
spl_autoload_register(static function (string $class): void {
    if (strpos($class, 'Pharaonic\\Laravel\\Translatable\\') === 0) {
        fwrite(STDOUT, 'loaded '.$class);
        exit(1);
    }
}, true, true);

$app = (new class('without') extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [SluggableServiceProvider::class, CategoriesServiceProvider::class];
    }
})->createApplication();

$app->make(Illuminate\Contracts\Console\Kernel::class)->call('migrate:fresh');
Schema::create();

$root = Category::create(['name' => 'Electronics']);
$child = Category::create(['name' => 'Phones', 'parent_id' => $root->getKey()]);
$post = Post::create();
$post->attachCategory($child);
$post->setPrimaryCategory($child);

$ok = $post->fresh()->categories->pluck('name')->all() === ['Phones']
    && $post->hasCategory($root, true)
    && $child->ancestors->pluck('slug')->all() === ['electronics']
    && Post::withAnyCategories([$root], true)->count() === 1;

echo $ok ? 'ok' : 'unexpected result';
