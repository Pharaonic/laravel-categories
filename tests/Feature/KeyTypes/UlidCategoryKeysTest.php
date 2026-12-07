<?php

declare(strict_types=1);

use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Concerns\UsesUlidCategoryKeys;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;

uses(UsesUlidCategoryKeys::class);

test('categories get ulid keys and the tree works', function () {
    $root = Category::create(['name' => 'Root']);
    $child = Category::create(['name' => 'Child', 'parent_id' => strtolower((string) $root->getKey())]);
    $post = Post::create();
    $post->attachCategory(strtolower((string) $child->getKey()));

    $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', (string) $root->getKey());
    $this->assertSame($root->getKey(), $child->fresh()->parent_id);
    $this->assertSame(1, Post::withAnyCategories([$root], true)->count());

    $root->delete();

    $this->assertSame(0, Category::query()->count());
    $this->assertSame([], $post->fresh()->categories->all());
});
