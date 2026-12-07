<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature\KeyTypes;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class UuidCategoryKeysTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.category_key_type', 'uuid');
    }

    public function test_categories_get_ordered_uuid_keys_and_the_tree_works(): void
    {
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
    }

    public function test_uuid_strings_are_keys_in_any_case(): void
    {
        $post = Post::create();
        $category = Category::create(['name' => 'A']);

        $post->attachCategories([strtoupper((string) $category->getKey())]);

        $this->assertTrue($post->hasCategory((string) $category->getKey()));
        $this->assertSame(1, Post::withAnyCategories([$category])->count());
        $this->assertTrue($category->is($post->setPrimaryCategory((string) $category->getKey())));
    }

    public function test_integer_keys_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::create()->attachCategory(1);
    }
}
