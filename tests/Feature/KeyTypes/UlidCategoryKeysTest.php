<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature\KeyTypes;

use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class UlidCategoryKeysTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.category_key_type', 'ulid');
        $config->set('pharaonic.categories.children_on_delete', 'cascade');
    }

    public function test_categories_get_ulid_keys_and_the_tree_works(): void
    {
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
    }
}
