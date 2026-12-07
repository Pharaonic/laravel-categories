<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature\KeyTypes;

use Illuminate\Support\Facades\Artisan;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\UuidPost;
use Pharaonic\Laravel\Categories\Tests\TestCase;

/**
 * One categorizables table for integer and UUID models: the "string" key type.
 */
class StringModelKeysTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.key_type', 'string');
    }

    public function test_integer_and_uuid_models_share_the_table(): void
    {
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
    }

    public function test_repair_finds_orphans_of_every_key_type(): void
    {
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
    }
}
