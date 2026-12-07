<?php

declare(strict_types=1);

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

const PACKAGE_EVENTS = [
    CategoryCreated::class, CategoryMoved::class, CategoryDeleted::class, CategoriesAttached::class,
    CategoriesDetached::class, CategoriesSynced::class, PrimaryCategoryChanged::class,
];

/**
 * Event::assertNothingDispatched() starts at Laravel 7.
 */
function eventsAssertNoPackageEvent(): void
{
    foreach (PACKAGE_EVENTS as $event) {
        Event::assertNotDispatched($event);
    }
}

test('tree events and their payloads', function () {
    Event::fake(PACKAGE_EVENTS);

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
});

test('link events carry only what changed', function () {
    $a = Category::create(['name' => 'A']);
    $b = Category::create(['name' => 'B']);
    $c = Category::create(['name' => 'C']);
    $post = Post::create();

    Event::fake(PACKAGE_EVENTS);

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
});

test('events wait for the outermost commit', function () {
    Event::fake(PACKAGE_EVENTS);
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
});

test('an inner commit followed by an outer rollback dispatches nothing', function () {
    Event::fake(PACKAGE_EVENTS);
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

    eventsAssertNoPackageEvent();
    $this->assertSame(0, Category::query()->count());
});

test('events can be turned off', function () {
    config(['pharaonic.categories.events' => false]);
    Event::fake(PACKAGE_EVENTS);

    Post::create()->attachCategory(Category::create(['name' => 'A']));

    eventsAssertNoPackageEvent();
});

test('suppression scopes nest and restore', function () {
    Event::fake(PACKAGE_EVENTS);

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
});

test('a change made in the scope stays silent when its transaction commits later', function () {
    Event::fake(PACKAGE_EVENTS);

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
});

test('laravel events are not suppressed', function () {
    $created = 0;
    Category::created(static function () use (&$created): void {
        $created++;
    });

    Category::withoutCategoryEvents(function (): void {
        Category::create(['name' => 'A']);
    });

    $this->assertSame(1, $created);
});
