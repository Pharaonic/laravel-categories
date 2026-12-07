<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature\KeyTypes;

use InvalidArgumentException;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\UuidPost;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class UuidModelKeysTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.key_type', 'uuid');
    }

    public function test_models_with_uuid_keys(): void
    {
        $post = UuidPost::create(['title' => 'a']);
        $category = Category::create(['name' => 'A']);

        $post->attachCategory($category);
        $post->setPrimaryCategory($category);

        $this->assertSame(['A'], $post->fresh()->categories->pluck('name')->all());
        $this->assertSame(['a'], UuidPost::withAnyCategories([$category])->pluck('title')->all());
        $this->assertSame(['a'], $category->models(UuidPost::class)->pluck('title')->all());
        $this->assertTrue($category->is($post->primaryCategory()));
    }

    public function test_models_with_integer_keys_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pharaonic.categories.key_type');

        Post::create()->attachCategory(Category::create(['name' => 'A']));
    }
}
