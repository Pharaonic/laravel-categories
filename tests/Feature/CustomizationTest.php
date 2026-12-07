<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Categories\Tests\Fixtures\CustomCategorizable;
use Pharaonic\Laravel\Categories\Tests\Fixtures\CustomCategory;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\TestCase;
use UnexpectedValueException;

class CustomizationTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.models.category', CustomCategory::class);
        $config->set('pharaonic.categories.models.categorizable', CustomCategorizable::class);
        $config->set('pharaonic.categories.tables', [
            'categories' => 'sections',
            'category_closure' => 'section_paths',
            'categorizables' => 'sectionables',
        ]);
    }

    public function test_custom_models_and_tables_are_used_everywhere(): void
    {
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
    }

    public function test_a_model_that_is_not_a_category_is_refused(): void
    {
        config(['pharaonic.categories.models.category' => Post::class]);

        $this->expectException(UnexpectedValueException::class);

        Post::create()->attachCategory(1);
    }
}
