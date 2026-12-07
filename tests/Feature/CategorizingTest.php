<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\SoftPost;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Video;

/**
 * A category in one of the forms the methods accept.
 */
function categorizingForm(string $form, Category $category): mixed
{
    switch ($form) {
        case 'integer key':
            return $category->getKey();
        case 'string of digits':
            return (string) $category->getKey();
        case 'collection':
            return Category::query()->whereKey($category->getKey())->get();
        case 'nested array':
            return [[$category->getKey()]];
        default:
            return $category;
    }
}

dataset('invalidCategories', function () {
    yield 'name' => ['News'];
    yield 'zero' => [0];
    yield 'negative' => [-1];
    yield 'float' => [1.0];
    yield 'leading zero' => ['01'];
    yield 'null in a list' => [[null]];
    yield 'object' => [new \stdClass];
});

beforeEach(function () {
    $this->news = Category::create(['name' => 'News', 'type' => 'post']);
    $this->sport = Category::create(['name' => 'Sport', 'type' => 'post']);
    $this->tech = Category::create(['name' => 'Tech', 'type' => 'video']);
});

test('categories are attached in order after the others', function () {
    $post = Post::create();

    $first = $post->attachCategory($this->sport);
    $attached = $post->attachCategories([$this->news, $this->sport, $this->tech]);

    $this->assertTrue($first->is($this->sport));
    $this->assertSame(['News', 'Sport', 'Tech'], $attached->pluck('name')->all());
    $this->assertSame(['Sport', 'News', 'Tech'], $post->categories->pluck('name')->all());
    $this->assertSame([1, 2, 3], $post->categories->pluck('pivot.position')->all());
    $this->assertSame(3, Categorizable::query()->count());
});

test('categories are given as models or keys', function (string $form) {
    $post = Post::create();

    $post->attachCategories(categorizingForm($form, $this->news));

    $this->assertTrue($post->hasCategory(categorizingForm($form, $this->news)));
    $this->assertSame(['News'], $post->categories->pluck('name')->all());
})->with(['model', 'integer key', 'string of digits', 'collection', 'nested array']);

test('names and other values are refused', function (mixed $value) {
    $this->expectException(InvalidArgumentException::class);

    Post::create()->attachCategories($value);
})->with('invalidCategories');

test('an unsaved category is refused', function () {
    $this->expectException(InvalidArgumentException::class);

    Post::create()->attachCategory(new Category(['name' => 'Unsaved']));
});

test('an unsaved model is refused', function () {
    $this->expectException(InvalidArgumentException::class);

    (new Post)->attachCategory($this->news);
});

test('a missing category refuses the whole attach', function () {
    $post = Post::create();

    try {
        $post->attachCategories([$this->news, 999]);
        $this->fail('The missing category was not refused.');
    } catch (ModelNotFoundException $exception) {
        $this->assertSame([999], $exception->getIds());
    }

    $this->assertSame(0, Categorizable::query()->count());
});

test('detach', function () {
    $post = Post::create();
    $post->attachCategories([$this->news, $this->sport]);

    $this->assertTrue($post->detachCategory($this->news));
    $this->assertFalse($post->detachCategory($this->news));
    $this->assertSame(0, $post->detachCategories([999, $this->tech]));
    $this->assertSame(['Sport'], $post->categories->pluck('name')->all());
});

test('sync within a type', function () {
    $post = Post::create();
    $post->attachCategories([$this->news, $this->tech]);

    $result = $post->syncCategories([$this->sport], 'post');

    $this->assertSame(['Sport'], $result['attached']->pluck('name')->all());
    $this->assertSame(['News'], $result['detached']->pluck('name')->all());
    $this->assertSame(['Tech', 'Sport'], $post->categories->pluck('name')->all());

    $result = $post->syncCategories([$this->sport, $this->news]);

    $this->assertSame(['News'], $result['attached']->pluck('name')->all());
    $this->assertSame(['Tech'], $result['detached']->pluck('name')->all());
    $this->assertSame(['Sport', 'News'], $post->categories->pluck('name')->all());

    $unchanged = $post->syncCategories([$this->sport, $this->news]);
    $this->assertTrue($unchanged['attached']->isEmpty() && $unchanged['detached']->isEmpty());

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('is not of the type [video]');

    $post->syncCategories([$this->news], 'video');
});

test('sync with an empty list clears the type', function () {
    $post = Post::create();
    $post->attachCategories([$this->news, $this->tech]);

    $post->syncCategories([], 'video');

    $this->assertSame(['News'], $post->categories->pluck('name')->all());
});

test('clear', function () {
    $post = Post::create();
    $post->attachCategories([$this->news, $this->sport, $this->tech]);

    $this->assertSame(1, $post->clearCategories('video'));
    $this->assertSame(0, $post->clearCategories(null));
    $this->assertSame(2, $post->clearCategories());
    $this->assertSame(0, Categorizable::query()->count());
});

test('categories of a type come from the loaded relation', function () {
    $post = Post::create();
    $post->attachCategories([$this->tech, $this->news]);
    $post->load('categories');

    DB::enableQueryLog();
    $this->assertSame(['News'], $post->categoriesOfType('post')->pluck('name')->all());
    $this->assertTrue($post->hasCategory($this->tech));
    $this->assertSame([], DB::getQueryLog());
    DB::disableQueryLog();
});

test('has any and all with descendants', function () {
    $football = Category::create(['name' => 'Football', 'parent_id' => $this->sport->getKey()]);
    $post = Post::create();
    $post->attachCategories([$football, $this->news]);

    $this->assertFalse($post->hasCategory($this->sport));
    $this->assertTrue($post->hasCategory($this->sport, true));
    $this->assertTrue($post->hasAnyCategories([$this->tech, $this->news]));
    $this->assertFalse($post->hasAnyCategories([]));
    $this->assertTrue($post->hasAllCategories([]));
    $this->assertFalse($post->hasAllCategories([$this->sport, $this->news]));
    $this->assertTrue($post->hasAllCategories([$this->sport, $this->news], true));
    $this->assertFalse($post->hasCategory(999));
});

test('reorder categories', function () {
    $post = Post::create();
    $post->attachCategories([$this->news, $this->sport, $this->tech]);

    $post->reorderCategories([$this->tech, $this->news]);

    $this->assertSame(['Tech', 'News', 'Sport'], $post->categories->pluck('name')->all());
    $this->assertSame([1, 2, 3], $post->categories->pluck('pivot.position')->all());
});

test('the models of a category', function () {
    $post = Post::create(['title' => 'A post']);
    $video = Video::create(['title' => 'A video']);
    $post->attachCategory($this->news);
    $video->attachCategory($this->news);

    $this->assertSame(['A post'], $this->news->models(Post::class)->pluck('title')->all());
    $this->assertSame(['A video'], $this->news->models(Video::class)->pluck('title')->all());
    $this->assertSame(2, $this->news->categorizables()->count());

    $this->expectException(InvalidArgumentException::class);

    $this->news->models(\stdClass::class);
});

test('a deleted model loses its categories', function () {
    $post = Post::create();
    $post->attachCategory($this->news);

    $post->delete();

    $this->assertSame(0, Categorizable::query()->count());
    $this->assertTrue($this->news->fresh()->exists);
});

test('a soft deleted model keeps its categories until it is force deleted', function () {
    $post = SoftPost::create();
    $post->attachCategory($this->news);

    $post->delete();
    $this->assertSame(1, Categorizable::query()->count());

    $post->restore();
    $this->assertTrue($post->hasCategory($this->news));

    $post->forceDelete();
    $this->assertSame(0, Categorizable::query()->count());
});

test('the cleanup policies can be changed', function () {
    config(['pharaonic.categories.cleanup_on_soft_delete' => true, 'pharaonic.categories.cleanup_on_force_delete' => false]);

    $soft = SoftPost::create();
    $soft->attachCategory($this->news);
    $soft->delete();
    $this->assertSame(0, Categorizable::query()->count());

    $post = Post::create();
    $post->attachCategory($this->news);
    $post->delete();
    $this->assertSame(1, Categorizable::query()->count());
});

test('a force deleted soft model keeps its links when cleanup on force delete is off', function () {
    config(['pharaonic.categories.cleanup_on_force_delete' => false]);

    $post = SoftPost::create();
    $post->attachCategory($this->news);

    $post->delete();
    $post->forceDelete();

    $this->assertSame(1, Categorizable::query()->count());
});

test('a restored model does not get back the links removed on soft delete', function () {
    config(['pharaonic.categories.cleanup_on_soft_delete' => true]);

    $post = SoftPost::create();
    $post->attachCategory($this->news);

    $post->delete();
    $post->restore();

    $this->assertFalse($post->fresh()->hasCategory($this->news));
    $this->assertSame(0, Categorizable::query()->count());
});
