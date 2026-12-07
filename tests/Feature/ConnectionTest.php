<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Concerns\UsesOtherConnection;
use Pharaonic\Laravel\Categories\Tests\Fixtures\OtherConnectionPost;

uses(UsesOtherConnection::class);

test('the migrations create the tables on the configured connection', function () {
    foreach (['categories', 'category_closure', 'categorizables'] as $table) {
        $this->assertTrue(DB::connection('other')->getSchemaBuilder()->hasTable($table), $table);
    }

    if (DB::connection()->getDriverName() === 'sqlite') {
        // Two in-memory SQLite connections are two databases.
        $this->assertFalse(DB::connection()->getSchemaBuilder()->hasTable('categories'));
    }
});

test('the tree links scopes and cleanup use the configured connection', function () {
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
});

test('a rollback on the configured connection undoes the tree write', function () {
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
});
