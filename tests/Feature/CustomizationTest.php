<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Categories\Tests\Concerns\UsesCustomModelsAndTables;
use Pharaonic\Laravel\Categories\Tests\Fixtures\CustomCategorizable;
use Pharaonic\Laravel\Categories\Tests\Fixtures\CustomCategory;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;

uses(UsesCustomModelsAndTables::class);

test('custom models and tables are used everywhere', function () {
    foreach (['sections', 'section_paths', 'sectionables'] as $table) {
        $this->assertTrue(Schema::hasTable($table), $table);
    }

    $root = CustomCategory::create(['name' => 'Root']);
    $child = CustomCategory::create(['name' => 'Child', 'parent_id' => $root->getKey()]);
    $post = Post::create();
    $post->setPrimaryCategory($child);

    $category = $post->categories->first();
    $this->assertInstanceOf(CustomCategory::class, $category);
    $this->assertInstanceOf(CustomCategorizable::class, $category->pivot);
    $this->assertSame('CHILD', $category->label());
    $this->assertInstanceOf(CustomCategory::class, $child->ancestors->first());
    $this->assertSame(1, Post::withAnyCategories([$root], true)->count());
});

test('a model that is not a category is refused', function () {
    config(['pharaonic.categories.models.category' => Post::class]);

    $this->expectException(UnexpectedValueException::class);

    Post::create()->attachCategory(1);
});
