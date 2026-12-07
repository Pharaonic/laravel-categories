<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Categories\Events\CategoriesAttached;
use Pharaonic\Laravel\Categories\Events\CategoriesDetached;
use Pharaonic\Laravel\Categories\Events\CategoriesSynced;
use Pharaonic\Laravel\Categories\Events\CategoryCreated;
use Pharaonic\Laravel\Categories\Events\CategoryDeleted;
use Pharaonic\Laravel\Categories\Events\CategoryMoved;
use Pharaonic\Laravel\Categories\Events\PrimaryCategoryChanged;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\TestCase;
use RuntimeException;

class EventsTest extends TestCase
{
    private const EVENTS = [
        CategoryCreated::class, CategoryMoved::class, CategoryDeleted::class, CategoriesAttached::class,
        CategoriesDetached::class, CategoriesSynced::class, PrimaryCategoryChanged::class,
    ];

    public function test_tree_events_and_their_payloads(): void
    {
        Event::fake(self::EVENTS);

        $root = Category::create(['name' => 'Root']);
        $child = Category::create(['name' => 'Child']);
        $child->moveTo($root);
        $child->moveTo($root, 1);
        $child->name = 'Renamed';
        $child->save();
        $child->delete();

        Event::assertDispatchedTimes(CategoryCreated::class, 2);
        Event::assertDispatchedTimes(CategoryMoved::class, 1);
        Event::assertDispatched(CategoryMoved::class, function (CategoryMoved $event) use ($child): bool {
            return $event->category === $child && $event->previousParentKey === null;
        });
        Event::assertDispatchedTimes(CategoryDeleted::class, 1);
    }

    public function test_link_events_carry_only_what_changed(): void
    {
        $a = Category::create(['name' => 'A']);
        $b = Category::create(['name' => 'B']);
        $c = Category::create(['name' => 'C']);
        $post = Post::create();

        Event::fake(self::EVENTS);

        $post->attachCategories([$a, $b]);
        $post->attachCategories([$a]);
        $post->detachCategories([$b, $c]);
        $post->detachCategories([$c]);
        $post->syncCategories([$c]);
        $post->syncCategories([$c]);
        $post->clearCategories();

        Event::assertDispatchedTimes(CategoriesAttached::class, 1);
        Event::assertDispatched(CategoriesAttached::class, function (CategoriesAttached $event) use ($post): bool {
            return $event->model === $post && $event->categories->pluck('name')->all() === ['A', 'B'];
        });
        Event::assertDispatchedTimes(CategoriesDetached::class, 2);
        Event::assertDispatched(CategoriesDetached::class, function (CategoriesDetached $event): bool {
            return $event->categories->pluck('name')->all() === ['B'];
        });
        Event::assertDispatchedTimes(CategoriesSynced::class, 1);
        Event::assertDispatched(CategoriesSynced::class, function (CategoriesSynced $event): bool {
            return $event->attached->pluck('name')->all() === ['C'] && $event->detached->pluck('name')->all() === ['A'];
        });
    }

    public function test_events_wait_for_the_outermost_commit(): void
    {
        Event::fake(self::EVENTS);
        $post = Post::create();

        DB::transaction(function () use ($post): void {
            DB::transaction(function () use ($post): void {
                $post->attachCategory(Category::create(['name' => 'A']));
            });

            Event::assertNotDispatched(CategoryCreated::class);
            Event::assertNotDispatched(CategoriesAttached::class);
        });

        Event::assertDispatchedTimes(CategoryCreated::class, 1);
        Event::assertDispatchedTimes(CategoriesAttached::class, 1);
    }

    public function test_an_inner_commit_followed_by_an_outer_rollback_dispatches_nothing(): void
    {
        Event::fake(self::EVENTS);
        $post = Post::create();

        try {
            DB::transaction(function () use ($post): void {
                DB::transaction(function () use ($post): void {
                    $post->attachCategory(Category::create(['name' => 'A']));
                });

                throw new RuntimeException('outer');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('outer', $exception->getMessage());
        }

        $this->assertNoPackageEvent();
        $this->assertSame(0, Category::query()->count());
    }

    public function test_events_can_be_turned_off(): void
    {
        config(['pharaonic.categories.events' => false]);
        Event::fake(self::EVENTS);

        Post::create()->attachCategory(Category::create(['name' => 'A']));

        $this->assertNoPackageEvent();
    }

    public function test_suppression_scopes_nest_and_restore(): void
    {
        Event::fake(self::EVENTS);

        $result = Category::withoutCategoryEvents(function (): string {
            Category::withoutCategoryEvents(function (): void {
                Category::create(['name' => 'A']);
            });

            Category::create(['name' => 'B']);

            return 'done';
        });

        try {
            Category::withoutCategoryEvents(function (): void {
                throw new RuntimeException('inside');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('inside', $exception->getMessage());
        }

        Category::create(['name' => 'C']);

        $this->assertSame('done', $result);
        Event::assertDispatchedTimes(CategoryCreated::class, 1);
        Event::assertDispatched(CategoryCreated::class, function (CategoryCreated $event): bool {
            return $event->category->name === 'C';
        });
    }

    public function test_a_change_made_in_the_scope_stays_silent_when_its_transaction_commits_later(): void
    {
        Event::fake(self::EVENTS);

        DB::transaction(function (): void {
            Category::withoutCategoryEvents(function (): void {
                Category::create(['name' => 'Silent']);
            });
            Category::create(['name' => 'Heard']);
        });

        Event::assertDispatchedTimes(CategoryCreated::class, 1);
        Event::assertDispatched(CategoryCreated::class, function (CategoryCreated $event): bool {
            return $event->category->name === 'Heard';
        });
    }

    public function test_laravel_events_are_not_suppressed(): void
    {
        $created = 0;
        Category::created(static function () use (&$created): void {
            $created++;
        });

        Category::withoutCategoryEvents(function (): void {
            Category::create(['name' => 'A']);
        });

        $this->assertSame(1, $created);
    }

    /**
     * Event::assertNothingDispatched() starts at Laravel 7.
     */
    private function assertNoPackageEvent(): void
    {
        foreach (self::EVENTS as $event) {
            Event::assertNotDispatched($event);
        }
    }
}
