<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Categories\Events\CategoriesAttached;
use Pharaonic\Laravel\Categories\Events\PrimaryCategoryChanged;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;

test('a model has no primary category by default', function () {
    $post = Post::create();
    $post->attachCategory(Category::create(['name' => 'A']));

    $this->assertNull($post->primaryCategory());
    $this->assertNull((new Post)->primaryCategory());
});

test('setting the primary category attaches it', function () {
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
});

test('one primary category per model', function () {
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
});

test('clearing the primary category', function () {
    $post = Post::create();
    $category = Category::create(['name' => 'A']);
    $post->setPrimaryCategory($category);

    $this->assertNull($post->setPrimaryCategory(null));
    $this->assertNull($post->primaryCategory());
    $this->assertTrue($post->hasCategory($category));
});

test('detaching the primary category leaves none', function () {
    $post = Post::create();
    $a = Category::create(['name' => 'A']);
    $b = Category::create(['name' => 'B']);
    $post->attachCategory($b);
    $post->setPrimaryCategory($a);

    $post->detachCategory($a);

    $this->assertNull($post->primaryCategory());
});

test('sync keeps a kept primary category', function () {
    $post = Post::create();
    $a = Category::create(['name' => 'A']);
    $b = Category::create(['name' => 'B']);
    $post->setPrimaryCategory($a);

    $post->syncCategories([$b, $a]);

    $this->assertTrue($a->is($post->primaryCategory()));

    $post->syncCategories([$b]);

    $this->assertNull($post->primaryCategory());
});

test('the database refuses a second primary category', function () {
    $post = Post::create();
    $a = Category::create(['name' => 'A']);
    $b = Category::create(['name' => 'B']);
    $post->attachCategory($b);
    $post->setPrimaryCategory($a);

    $this->expectException(QueryException::class);

    DB::table('categorizables')->where('category_id', $b->getKey())->update(['is_primary' => true]);
});

test('the primary category is read from the loaded relation', function () {
    $post = Post::create();
    $post->setPrimaryCategory(Category::create(['name' => 'A']));
    $post = Post::with('categories')->findOrFail($post->getKey());

    DB::enableQueryLog();
    $this->assertSame('A', $post->primaryCategory()?->name);
    $this->assertSame([], DB::getQueryLog());
    DB::disableQueryLog();
});
