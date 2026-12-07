<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Categories\CategoriesServiceProvider;
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\MessageFormatter;

test('the configuration is merged under pharaonic categories', function () {
    $this->assertSame('integer', config('pharaonic.categories.key_type'));
    $this->assertSame('integer', config('pharaonic.categories.category_key_type'));
    $this->assertSame('restrict', config('pharaonic.categories.children_on_delete'));
    $this->assertTrue(config('pharaonic.categories.events'));
});

test('publishable groups', function () {
    foreach (['categories-config', 'categories-migrations', 'categories-translations', 'pharaonic-config', 'pharaonic-migrations', 'pharaonic-translations', 'laravel-categories', 'pharaonic'] as $tag) {
        $this->assertNotEmpty(ServiceProvider::pathsToPublish(CategoriesServiceProvider::class, $tag), $tag);
    }

    $config = ServiceProvider::pathsToPublish(CategoriesServiceProvider::class, 'categories-config');
    $this->assertSame($this->app->configPath('pharaonic/categories.php'), array_values($config)[0]);
});

test('the repair command is registered', function () {
    $this->assertArrayHasKey('categories:repair', Artisan::all());
});

test('the migrations refuse existing tables', function () {
    if (! class_exists(\CreatePharaonicCategoriesTable::class, false)) {
        require __DIR__.'/../../database/migrations/2026_12_06_000001_create_pharaonic_categories_table.php';
    }

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('[categories] already exists');

    (new \CreatePharaonicCategoriesTable)->up();
});

test('the migrations roll back', function () {
    $this->assertSame(0, Artisan::call('migrate:rollback'));
    $this->assertFalse(Schema::hasTable('categories'));
    $this->assertFalse(Schema::hasTable('category_closure'));
    $this->assertFalse(Schema::hasTable('categorizables'));
});

test('messages are translated and follow the locale', function () {
    app()->setLocale('ar');
    $this->assertSame('يجب أن يكون التصنيف وأبوه من النوع نفسه.', MessageFormatter::format('parent_type'));

    app()->setLocale('fr');
    $this->assertSame('A category and its parent must be of the same type.', MessageFormatter::format('parent_type'));
});

test('an exception message takes the locale of the moment it is raised', function () {
    $root = Category::create(['name' => 'Root']);
    Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);

    foreach (['ar' => 'للتصنيف تصنيفات فرعية', 'en' => 'The category has children'] as $locale => $start) {
        app()->setLocale($locale);

        try {
            $root->delete();
            $this->fail('The delete was not refused.');
        } catch (CategoryTreeException $exception) {
            $this->assertStringStartsWith($start, $exception->getMessage());
        }
    }
});

test('applications can override messages', function () {
    app('translator')->addLines(['messages.cycle' => 'Custom cycle message.'], 'en', 'categories');

    $this->assertSame('Custom cycle message.', MessageFormatter::format('cycle'));
});

test('english and arabic have the same messages', function () {
    $en = require __DIR__.'/../../resources/lang/en/messages.php';
    $ar = require __DIR__.'/../../resources/lang/ar/messages.php';

    $this->assertSame(array_keys($en), array_keys($ar));
});

test('an invalid setting is refused', function () {
    config(['pharaonic.categories.children_on_delete' => 'orphan']);
    $root = Category::create(['name' => 'Root']);

    $this->expectException(UnexpectedValueException::class);
    $this->expectExceptionMessage('pharaonic.categories.children_on_delete');

    Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);
    $root->delete();
});

test('the configuration can be cached', function () {
    // config:cache writes the configuration with var_export(); Testbench 4
    // has no application skeleton to run the command itself.
    $file = tempnam(sys_get_temp_dir(), 'categories-config-');
    $this->assertIsString($file);

    try {
        file_put_contents($file, '<?php return '.var_export(config('pharaonic.categories'), true).';');
        $cached = require $file;
    } finally {
        unlink($file);
    }

    $this->assertSame(config('pharaonic.categories'), $cached);

    config(['pharaonic.categories' => $cached]);
    $root = Category::create(['name' => 'Root']);
    $this->assertSame('root', $root->slug);
});
