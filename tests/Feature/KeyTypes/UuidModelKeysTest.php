<?php

declare(strict_types=1);

use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Concerns\UsesUuidModelKeys;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\UuidPost;

uses(UsesUuidModelKeys::class);

test('models with uuid keys', function () {
    $post = UuidPost::create(['title' => 'a']);
    $category = Category::create(['name' => 'A']);

    $post->attachCategory($category);
    $post->setPrimaryCategory($category);

    $this->assertSame(['A'], $post->fresh()->categories->pluck('name')->all());
    $this->assertSame(['a'], UuidPost::withAnyCategories([$category])->pluck('title')->all());
    $this->assertSame(['a'], $category->models(UuidPost::class)->pluck('title')->all());
    $this->assertTrue($category->is($post->primaryCategory()));
});

test('models with integer keys are refused', function () {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('pharaonic.categories.key_type');

    Post::create()->attachCategory(Category::create(['name' => 'A']));
});
