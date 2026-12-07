<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Concerns\UsesStringModelKeys;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\UuidPost;

uses(UsesStringModelKeys::class);

/*
 * One categorizables table for integer and UUID models: the "string" key type.
 */

test('integer and uuid models share the table', function () {
    $a = Category::create(['name' => 'A']);
    $b = Category::create(['name' => 'B', 'parent_id' => $a->getKey()]);
    $post = Post::create(['title' => 'int']);
    $uuid = UuidPost::create(['title' => 'uuid']);
    $other = UuidPost::create(['title' => 'other']);

    $post->attachCategories([$a, $b]);
    $uuid->attachCategories([$a, $b]);
    $other->attachCategories([$b]);

    $this->assertSame(['A', 'B'], $uuid->fresh()->categories->pluck('name')->all());
    $this->assertSame(['uuid'], UuidPost::withAllCategories([$a, $b])->pluck('title')->all());
    $this->assertSame(['other', 'uuid'], UuidPost::withAnyCategories([$a], true)->orderBy('title')->pluck('title')->all());
    $this->assertSame(['int'], Post::withAnyCategories([$a])->pluck('title')->all());
    $this->assertSame(['uuid'], $a->models(UuidPost::class)->pluck('title')->all());
    $this->assertSame(1, (int) UuidPost::query()->withCategoriesCount()->where('title', 'other')->value('categories_count'));
    $this->assertSame(['B'], UuidPost::with('categories')->where('title', 'other')->firstOrFail()->categories->pluck('name')->all());
});

test('repair finds orphans of every key type', function () {
    $category = Category::create(['name' => 'A']);
    $post = Post::create();
    $uuid = UuidPost::create();
    $gone = UuidPost::create();
    $post->attachCategory($category);
    $uuid->attachCategory($category);
    $gone->attachCategory($category);
    UuidPost::query()->whereKey($gone->getKey())->delete();

    $this->assertSame(0, Artisan::call('categories:repair', ['--apply' => true]));
    $this->assertSame(2, Categorizable::query()->count());
});
