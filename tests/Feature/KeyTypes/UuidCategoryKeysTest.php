<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Concerns\UsesUuidCategoryKeys;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;

uses(UsesUuidCategoryKeys::class);

test('categories get ordered uuid keys and the tree works', function () {
    $root = Category::create(['name' => 'Root']);
    $child = Category::create(['name' => 'Child', 'parent_id' => $root->getKey()]);
    $leaf = Category::create(['name' => 'Leaf', 'parent_id' => strtoupper((string) $child->getKey())]);

    $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $root->getKey());
    $this->assertTrue(strcmp((string) $root->getKey(), (string) $child->getKey()) < 0);
    $this->assertSame(['Root', 'Child'], $leaf->ancestors->pluck('name')->all());
    $this->assertSame($child->getKey(), $leaf->fresh()->parent_id);

    $child->moveTo(null);
    $this->assertSame(['Child'], $leaf->fresh()->ancestors->pluck('name')->all());
    $this->assertSame(2, DB::table('category_closure')->where('descendant_id', $leaf->getKey())->count());
});

test('uuid strings are keys in any case', function () {
    $post = Post::create();
    $category = Category::create(['name' => 'A']);

    $post->attachCategories([strtoupper((string) $category->getKey())]);

    $this->assertTrue($post->hasCategory((string) $category->getKey()));
    $this->assertSame(1, Post::withAnyCategories([$category])->count());
    $this->assertTrue($category->is($post->setPrimaryCategory((string) $category->getKey())));
});

test('integer keys are refused', function () {
    $this->expectException(InvalidArgumentException::class);

    Post::create()->attachCategory(1);
});
