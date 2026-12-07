<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Categories\Events\CategoriesAttached;
use Pharaonic\Laravel\Categories\Events\PrimaryCategoryChanged;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class PrimaryCategoryTest extends TestCase
{
    public function test_a_model_has_no_primary_category_by_default(): void
    {
        $post = Post::create();
        $post->attachCategory(Category::create(['name' => 'A']));

        $this->assertNull($post->primaryCategory());
        $this->assertNull((new Post)->primaryCategory());
    }

    public function test_setting_the_primary_category_attaches_it(): void
    {
        Event::fake([CategoriesAttached::class, PrimaryCategoryChanged::class]);
        $post = Post::create();
        $category = Category::create(['name' => 'Main']);

        $primary = $post->setPrimaryCategory($category->getKey());

        $this->assertTrue($category->is($primary));
        $this->assertTrue($category->is($post->primaryCategory()));
        $this->assertTrue($post->categories->first()->pivot->is_primary);
        Event::assertDispatchedTimes(CategoriesAttached::class, 1);
        Event::assertDispatched(PrimaryCategoryChanged::class, function (PrimaryCategoryChanged $event) use ($category): bool {
            return $event->category !== null && $event->category->is($category) && $event->previous === null;
        });
    }

    public function test_one_primary_category_per_model(): void
    {
        $post = Post::create();
        $other = Post::create();
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B']);
        $other->setPrimaryCategory($a);
        $post->attachCategories([$a, $b]);

        Event::fake([PrimaryCategoryChanged::class]);

        $post->setPrimaryCategory($a);
        $post->setPrimaryCategory($b);
        $post->setPrimaryCategory($b);

        $this->assertTrue($b->is($post->primaryCategory()));
        $this->assertSame([false, true], $post->categories->pluck('pivot.is_primary')->all());
        $this->assertTrue($a->is($other->primaryCategory()));
        $this->assertSame(2, Categorizable::query()->where('is_primary', true)->count());

        Event::assertDispatchedTimes(PrimaryCategoryChanged::class, 2);
        Event::assertDispatched(PrimaryCategoryChanged::class, function (PrimaryCategoryChanged $event) use ($a, $b): bool {
            return $event->category !== null && $event->category->is($b) && $event->previous !== null && $event->previous->is($a);
        });
    }

    public function test_clearing_the_primary_category(): void
    {
        $post = Post::create();
        $category = Category::create(['name' => 'A']);
        $post->setPrimaryCategory($category);

        $this->assertNull($post->setPrimaryCategory(null));
        $this->assertNull($post->primaryCategory());
        $this->assertTrue($post->hasCategory($category));
    }

    public function test_detaching_the_primary_category_leaves_none(): void
    {
        $post = Post::create();
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B']);
        $post->attachCategory($b);
        $post->setPrimaryCategory($a);

        $post->detachCategory($a);

        $this->assertNull($post->primaryCategory());
    }

    public function test_sync_keeps_a_kept_primary_category(): void
    {
        $post = Post::create();
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B']);
        $post->setPrimaryCategory($a);

        $post->syncCategories([$b, $a]);

        $this->assertTrue($a->is($post->primaryCategory()));

        $post->syncCategories([$b]);

        $this->assertNull($post->primaryCategory());
    }

    public function test_the_database_refuses_a_second_primary_category(): void
    {
        $post = Post::create();
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B']);
        $post->attachCategory($b);
        $post->setPrimaryCategory($a);

        $this->expectException(QueryException::class);

        DB::table('categorizables')->where('category_id', $b->getKey())->update(['is_primary' => true]);
    }

    public function test_the_primary_category_is_read_from_the_loaded_relation(): void
    {
        $post = Post::create();
        $post->setPrimaryCategory(Category::create(['name' => 'A']));
        $post = Post::with('categories')->findOrFail($post->getKey());

        DB::enableQueryLog();
        $this->assertSame('A', $post->primaryCategory()?->name);
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
    }
}
