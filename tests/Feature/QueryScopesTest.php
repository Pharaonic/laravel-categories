<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Video;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class QueryScopesTest extends TestCase
{
    private Category $sport;

    private Category $football;

    private Category $news;

    private Category $tag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sport = Category::create(['name' => 'Sport', 'type' => 'post']);
        $this->football = Category::create(['name' => 'Football', 'parent_id' => $this->sport->getKey()]);
        $this->news = Category::create(['name' => 'News', 'type' => 'post']);
        $this->tag = Category::create(['name' => 'Featured', 'type' => 'flag']);

        Post::create(['title' => 'match'])->attachCategories([$this->football, $this->tag]);
        Post::create(['title' => 'headline'])->attachCategories([$this->news]);
        Post::create(['title' => 'both'])->attachCategories([$this->sport, $this->news]);
        Post::create(['title' => 'none']);
        Video::create(['title' => 'video'])->attachCategories([$this->sport]);
    }

    public function test_with_any_categories(): void
    {
        $this->assertSame(['both'], $this->titles(Post::withAnyCategories([$this->sport])));
        $this->assertSame(['match', 'both'], $this->titles(Post::withAnyCategories([$this->sport], true)));
        $this->assertSame([], $this->titles(Post::withAnyCategories([])));
        $this->assertSame([], $this->titles(Post::withAnyCategories([999])));
    }

    public function test_with_all_categories(): void
    {
        $this->assertSame(['both'], $this->titles(Post::withAllCategories([$this->sport, $this->news])));
        $this->assertSame(['match'], $this->titles(Post::withAllCategories([$this->sport, $this->tag], true)));
        $this->assertSame(['match', 'headline', 'both', 'none'], $this->titles(Post::withAllCategories([])));
    }

    public function test_without_categories(): void
    {
        $this->assertSame(['match', 'headline', 'none'], $this->titles(Post::withoutCategories([$this->sport])));
        $this->assertSame(['headline', 'none'], $this->titles(Post::withoutCategories([$this->sport], true)));
        $this->assertSame(['none'], $this->titles(Post::withoutAnyCategories()));
        $this->assertSame(['headline', 'both', 'none'], $this->titles(Post::withoutAnyCategories('flag')));
    }

    public function test_with_categories_count(): void
    {
        $counts = Post::withCategoriesCount()->orderBy('id')->pluck('categories_count')->map(static function ($count): int {
            return (int) $count;
        })->all();
        $this->assertSame([2, 1, 2, 0], $counts);

        $flags = Post::withCategoriesCount('flag')->orderBy('id')->pluck('categories_count')->map(static function ($count): int {
            return (int) $count;
        })->all();
        $this->assertSame([1, 0, 0, 0], $flags);
    }

    public function test_scopes_combine(): void
    {
        $this->assertSame(['both'], $this->titles(Post::withAnyCategories([$this->sport], true)->withoutCategories([$this->tag])));
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return list<string>
     */
    private function titles($query): array
    {
        return $query->orderBy('id')->pluck('title')->all();
    }
}
