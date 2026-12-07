<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\OtherConnectionPost;
use Pharaonic\Laravel\Categories\Tests\TestCase;
use RuntimeException;

class ConnectionTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('database.connections.other', self::connection());
        $config->set('pharaonic.categories.connection', 'other');
    }

    protected function freshDatabase(): void
    {
        parent::freshDatabase();

        $schema = DB::connection('other')->getSchemaBuilder();

        // On MySQL, MariaDB and PostgreSQL both connections open the same database.
        if (! $schema->hasTable('posts')) {
            $schema->create('posts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('title')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_the_migrations_create_the_tables_on_the_configured_connection(): void
    {
        foreach (['categories', 'category_closure', 'categorizables'] as $table) {
            $this->assertTrue(DB::connection('other')->getSchemaBuilder()->hasTable($table), $table);
        }

        if (DB::connection()->getDriverName() === 'sqlite') {
            // Two in-memory SQLite connections are two databases.
            $this->assertFalse(DB::connection()->getSchemaBuilder()->hasTable('categories'));
        }
    }

    public function test_the_tree_links_scopes_and_cleanup_use_the_configured_connection(): void
    {
        $root = Category::create(['name' => 'Root']);
        $child = Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);
        $post = OtherConnectionPost::create();

        $post->attachCategories([$root]);
        $post->syncCategories([$child]);
        $post->setPrimaryCategory($child);

        $this->assertSame('other', Category::query()->getConnection()->getName());
        $this->assertSame(['Root'], $child->ancestors->pluck('name')->all());
        $this->assertSame(['Child'], OtherConnectionPost::with('categories')->findOrFail($post->getKey())->categories->pluck('name')->all());
        $this->assertSame(1, OtherConnectionPost::withAnyCategories([$root], true)->count());

        $post->delete();

        $this->assertSame(0, DB::connection('other')->table('categorizables')->count());
    }

    public function test_a_rollback_on_the_configured_connection_undoes_the_tree_write(): void
    {
        $root = Category::create(['name' => 'Root']);

        try {
            DB::connection('other')->transaction(function () use ($root): void {
                Category::create(['name' => 'Lost', 'parent_id' => $root->getKey()]);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertSame(['Root'], Category::query()->pluck('name')->all());
        $this->assertSame(1, DB::connection('other')->table('category_closure')->count());
    }
}
