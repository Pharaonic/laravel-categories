<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\SoftPost;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Video;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class CategorizingTest extends TestCase
{
    private Category $news;

    private Category $sport;

    private Category $tech;

    protected function setUp(): void
    {
        parent::setUp();

        $this->news = Category::create(['name' => 'News', 'type' => 'post']);
        $this->sport = Category::create(['name' => 'Sport', 'type' => 'post']);
        $this->tech = Category::create(['name' => 'Tech', 'type' => 'video']);
    }

    public function test_categories_are_attached_in_order_after_the_others(): void
    {
        $post = Post::create();

        $first = $post->attachCategory($this->sport);
        $attached = $post->attachCategories([$this->news, $this->sport, $this->tech]);

        $this->assertTrue($first->is($this->sport));
        $this->assertSame(['News', 'Sport', 'Tech'], $attached->pluck('name')->all());
        $this->assertSame(['Sport', 'News', 'Tech'], $post->categories->pluck('name')->all());
        $this->assertSame([1, 2, 3], $post->categories->pluck('pivot.position')->all());
        $this->assertSame(3, Categorizable::query()->count());
    }

    /**
     * @return iterable<string, array{0: callable(Category): mixed}>
     */
    public function categoryForms(): iterable
    {
        yield 'model' => [static function (Category $category) {
            return $category;
        }];
        yield 'integer key' => [static function (Category $category) {
            return $category->getKey();
        }];
        yield 'string of digits' => [static function (Category $category) {
            return (string) $category->getKey();
        }];
        yield 'collection' => [static function (Category $category) {
            return Category::query()->whereKey($category->getKey())->get();
        }];
        yield 'nested array' => [static function (Category $category) {
            return [[$category->getKey()]];
        }];
    }

    /**
     * @dataProvider categoryForms
     */
    public function test_categories_are_given_as_models_or_keys(callable $form): void
    {
        $post = Post::create();

        $post->attachCategories($form($this->news));

        $this->assertTrue($post->hasCategory($form($this->news)));
        $this->assertSame(['News'], $post->categories->pluck('name')->all());
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public function invalidCategories(): iterable
    {
        yield 'name' => ['News'];
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'float' => [1.0];
        yield 'leading zero' => ['01'];
        yield 'null in a list' => [[null]];
        yield 'object' => [new \stdClass];
    }

    /**
     * @dataProvider invalidCategories
     */
    public function test_names_and_other_values_are_refused(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::create()->attachCategories($value);
    }

    public function test_an_unsaved_category_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::create()->attachCategory(new Category(['name' => 'Unsaved']));
    }

    public function test_an_unsaved_model_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Post)->attachCategory($this->news);
    }

    public function test_a_missing_category_refuses_the_whole_attach(): void
    {
        $post = Post::create();

        try {
            $post->attachCategories([$this->news, 999]);
            $this->fail('The missing category was not refused.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame([999], $exception->getIds());
        }

        $this->assertSame(0, Categorizable::query()->count());
    }

    public function test_detach(): void
    {
        $post = Post::create();
        $post->attachCategories([$this->news, $this->sport]);

        $this->assertTrue($post->detachCategory($this->news));
        $this->assertFalse($post->detachCategory($this->news));
        $this->assertSame(0, $post->detachCategories([999, $this->tech]));
        $this->assertSame(['Sport'], $post->categories->pluck('name')->all());
    }

    public function test_sync_within_a_type(): void
    {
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
    }

    public function test_sync_with_an_empty_list_clears_the_type(): void
    {
        $post = Post::create();
        $post->attachCategories([$this->news, $this->tech]);

        $post->syncCategories([], 'video');

        $this->assertSame(['News'], $post->categories->pluck('name')->all());
    }

    public function test_clear(): void
    {
        $post = Post::create();
        $post->attachCategories([$this->news, $this->sport, $this->tech]);

        $this->assertSame(1, $post->clearCategories('video'));
        $this->assertSame(0, $post->clearCategories(null));
        $this->assertSame(2, $post->clearCategories());
        $this->assertSame(0, Categorizable::query()->count());
    }

    public function test_categories_of_a_type_come_from_the_loaded_relation(): void
    {
        $post = Post::create();
        $post->attachCategories([$this->tech, $this->news]);
        $post->load('categories');

        DB::enableQueryLog();
        $this->assertSame(['News'], $post->categoriesOfType('post')->pluck('name')->all());
        $this->assertTrue($post->hasCategory($this->tech));
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_has_any_and_all_with_descendants(): void
    {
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
    }

    public function test_reorder_categories(): void
    {
        $post = Post::create();
        $post->attachCategories([$this->news, $this->sport, $this->tech]);

        $post->reorderCategories([$this->tech, $this->news]);

        $this->assertSame(['Tech', 'News', 'Sport'], $post->categories->pluck('name')->all());
        $this->assertSame([1, 2, 3], $post->categories->pluck('pivot.position')->all());
    }

    public function test_the_models_of_a_category(): void
    {
        $post = Post::create(['title' => 'A post']);
        $video = Video::create(['title' => 'A video']);
        $post->attachCategory($this->news);
        $video->attachCategory($this->news);

        $this->assertSame(['A post'], $this->news->models(Post::class)->pluck('title')->all());
        $this->assertSame(['A video'], $this->news->models(Video::class)->pluck('title')->all());
        $this->assertSame(2, $this->news->categorizables()->count());

        $this->expectException(InvalidArgumentException::class);

        $this->news->models(\stdClass::class);
    }

    public function test_a_deleted_model_loses_its_categories(): void
    {
        $post = Post::create();
        $post->attachCategory($this->news);

        $post->delete();

        $this->assertSame(0, Categorizable::query()->count());
        $this->assertTrue($this->news->fresh()->exists);
    }

    public function test_a_soft_deleted_model_keeps_its_categories_until_it_is_force_deleted(): void
    {
        $post = SoftPost::create();
        $post->attachCategory($this->news);

        $post->delete();
        $this->assertSame(1, Categorizable::query()->count());

        $post->restore();
        $this->assertTrue($post->hasCategory($this->news));

        $post->forceDelete();
        $this->assertSame(0, Categorizable::query()->count());
    }

    public function test_the_cleanup_policies_can_be_changed(): void
    {
        config(['pharaonic.categories.cleanup_on_soft_delete' => true, 'pharaonic.categories.cleanup_on_force_delete' => false]);

        $soft = SoftPost::create();
        $soft->attachCategory($this->news);
        $soft->delete();
        $this->assertSame(0, Categorizable::query()->count());

        $post = Post::create();
        $post->attachCategory($this->news);
        $post->delete();
        $this->assertSame(1, Categorizable::query()->count());
    }

    public function test_a_force_deleted_soft_model_keeps_its_links_when_cleanup_on_force_delete_is_off(): void
    {
        config(['pharaonic.categories.cleanup_on_force_delete' => false]);

        $post = SoftPost::create();
        $post->attachCategory($this->news);

        $post->delete();
        $post->forceDelete();

        $this->assertSame(1, Categorizable::query()->count());
    }

    public function test_a_restored_model_does_not_get_back_the_links_removed_on_soft_delete(): void
    {
        config(['pharaonic.categories.cleanup_on_soft_delete' => true]);

        $post = SoftPost::create();
        $post->attachCategory($this->news);

        $post->delete();
        $post->restore();

        $this->assertFalse($post->fresh()->hasCategory($this->news));
        $this->assertSame(0, Categorizable::query()->count());
    }
}
