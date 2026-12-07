<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Categories\CategoriesServiceProvider;
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\MessageFormatter;
use Pharaonic\Laravel\Categories\Tests\TestCase;
use RuntimeException;
use UnexpectedValueException;

class PackageTest extends TestCase
{
    public function test_the_configuration_is_merged_under_pharaonic_categories(): void
    {
        $this->assertSame('integer', config('pharaonic.categories.key_type'));
        $this->assertSame('integer', config('pharaonic.categories.category_key_type'));
        $this->assertSame('restrict', config('pharaonic.categories.children_on_delete'));
        $this->assertTrue(config('pharaonic.categories.events'));
    }

    public function test_publishable_groups(): void
    {
        foreach (['categories-config', 'categories-migrations', 'categories-translations', 'pharaonic-config', 'pharaonic-migrations', 'pharaonic-translations', 'laravel-categories', 'pharaonic'] as $tag) {
            $this->assertNotEmpty(ServiceProvider::pathsToPublish(CategoriesServiceProvider::class, $tag), $tag);
        }

        $config = ServiceProvider::pathsToPublish(CategoriesServiceProvider::class, 'categories-config');
        $this->assertSame($this->app->configPath('pharaonic/categories.php'), array_values($config)[0]);
    }

    public function test_the_repair_command_is_registered(): void
    {
        $this->assertArrayHasKey('categories:repair', Artisan::all());
    }

    public function test_the_migrations_refuse_existing_tables(): void
    {
        if (! class_exists(\CreatePharaonicCategoriesTable::class, false)) {
            require __DIR__.'/../../database/migrations/2026_12_06_000001_create_pharaonic_categories_table.php';
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('[categories] already exists');

        (new \CreatePharaonicCategoriesTable)->up();
    }

    public function test_the_migrations_roll_back(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback'));
        $this->assertFalse(Schema::hasTable('categories'));
        $this->assertFalse(Schema::hasTable('category_closure'));
        $this->assertFalse(Schema::hasTable('categorizables'));
    }

    public function test_messages_are_translated_and_follow_the_locale(): void
    {
        app()->setLocale('ar');
        $this->assertSame('يجب أن يكون التصنيف وأبوه من النوع نفسه.', MessageFormatter::format('parent_type'));

        app()->setLocale('fr');
        $this->assertSame('A category and its parent must be of the same type.', MessageFormatter::format('parent_type'));
    }

    public function test_an_exception_message_takes_the_locale_of_the_moment_it_is_raised(): void
    {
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
    }

    public function test_applications_can_override_messages(): void
    {
        app('translator')->addLines(['messages.cycle' => 'Custom cycle message.'], 'en', 'categories');

        $this->assertSame('Custom cycle message.', MessageFormatter::format('cycle'));
    }

    public function test_english_and_arabic_have_the_same_messages(): void
    {
        $en = require __DIR__.'/../../resources/lang/en/messages.php';
        $ar = require __DIR__.'/../../resources/lang/ar/messages.php';

        $this->assertSame(array_keys($en), array_keys($ar));
    }

    public function test_an_invalid_setting_is_refused(): void
    {
        config(['pharaonic.categories.children_on_delete' => 'orphan']);
        $root = Category::create(['name' => 'Root']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('pharaonic.categories.children_on_delete');

        Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);
        $root->delete();
    }

    public function test_the_configuration_can_be_cached(): void
    {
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
    }
}
