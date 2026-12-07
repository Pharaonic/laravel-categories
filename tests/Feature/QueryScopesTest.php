<?php

declare(strict_types=1);

use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Video;

/**
 * @param  \Illuminate\Database\Eloquent\Builder  $query
 * @return list<string>
 */
function scopesTitles($query): array
{
    return $query->orderBy('id')->pluck('title')->all();
}

beforeEach(function () {
    $this->sport = Category::create(['name' => 'Sport', 'type' => 'post']);
    $this->football = Category::create(['name' => 'Football', 'parent_id' => $this->sport->getKey()]);
    $this->news = Category::create(['name' => 'News', 'type' => 'post']);
    $this->tag = Category::create(['name' => 'Featured', 'type' => 'flag']);

    Post::create(['title' => 'match'])->attachCategories([$this->football, $this->tag]);
    Post::create(['title' => 'headline'])->attachCategories([$this->news]);
    Post::create(['title' => 'both'])->attachCategories([$this->sport, $this->news]);
    Post::create(['title' => 'none']);
    Video::create(['title' => 'video'])->attachCategories([$this->sport]);
});

test('with any categories', function () {
    $this->assertSame(['both'], scopesTitles(Post::withAnyCategories([$this->sport])));
    $this->assertSame(['match', 'both'], scopesTitles(Post::withAnyCategories([$this->sport], true)));
    $this->assertSame([], scopesTitles(Post::withAnyCategories([])));
    $this->assertSame([], scopesTitles(Post::withAnyCategories([999])));
});

test('with all categories', function () {
    $this->assertSame(['both'], scopesTitles(Post::withAllCategories([$this->sport, $this->news])));
    $this->assertSame(['match'], scopesTitles(Post::withAllCategories([$this->sport, $this->tag], true)));
    $this->assertSame(['match', 'headline', 'both', 'none'], scopesTitles(Post::withAllCategories([])));
});

test('without categories', function () {
    $this->assertSame(['match', 'headline', 'none'], scopesTitles(Post::withoutCategories([$this->sport])));
    $this->assertSame(['headline', 'none'], scopesTitles(Post::withoutCategories([$this->sport], true)));
    $this->assertSame(['none'], scopesTitles(Post::withoutAnyCategories()));
    $this->assertSame(['headline', 'both', 'none'], scopesTitles(Post::withoutAnyCategories('flag')));
});

test('with categories count', function () {
    $counts = Post::withCategoriesCount()->orderBy('id')->pluck('categories_count')->map(static function ($count): int {
        return (int) $count;
    })->all();
    $this->assertSame([2, 1, 2, 0], $counts);

    $flags = Post::withCategoriesCount('flag')->orderBy('id')->pluck('categories_count')->map(static function ($count): int {
        return (int) $count;
    })->all();
    $this->assertSame([1, 0, 0, 0], $flags);
});

test('scopes combine', function () {
    $this->assertSame(['both'], scopesTitles(Post::withAnyCategories([$this->sport], true)->withoutCategories([$this->tag])));
});
