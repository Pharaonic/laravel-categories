<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Pharaonic\Laravel\Categories\Events\CategoriesAttached;
use Pharaonic\Laravel\Categories\Events\CategoryCreated;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\Transactions;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;

/*
 * Octane and queue workers serve many requests and jobs from one process:
 * nothing one of them leaves behind reaches the next.
 */

function lifecycleInSandbox(callable $callback, bool $freshBase = true): void
{
    $app = app();

    if ($freshBase) {
        $app->forgetInstance(Transactions::class);
    }

    $sandbox = clone $app;
    test()->assertInstanceOf(Application::class, $sandbox);

    Container::setInstance($sandbox);
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($sandbox);

    try {
        $callback();
    } finally {
        Container::setInstance($app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
    }
}

test('the transaction tracker is bound per lifecycle', function () {
    $this->assertTrue($this->app->bound(Transactions::class));
    $this->assertTrue($this->app->isShared(Transactions::class));

    // scoped() exists from Laravel 8; scoped instances are dropped between requests and jobs.
    if (method_exists($this->app, 'forgetScopedInstances')) {
        $first = Transactions::current();
        $this->app->forgetScopedInstances();
        $this->assertNotSame($first, Transactions::current());
    }
});

test('events wait for the commit in a per request application copy', function () {
    // Octane serves each request from a copy of the booted application and
    // makes it the current container. The tracker is resolved inside it.
    lifecycleInSandbox(function (): void {
        Event::fake([CategoriesAttached::class]);
        $post = Post::create();
        $category = Category::create(['name' => 'A']);

        DB::transaction(function () use ($post, $category): void {
            $post->attachCategory($category);
            Event::assertNotDispatched(CategoriesAttached::class);
        });

        Event::assertDispatchedTimes(CategoriesAttached::class, 1);
    });
});

test('the listeners and the dispatch share the tracker of the request copy', function () {
    // The base application already holds a tracker (it ran a transaction
    // while booting); the copy serving the request gets its own, as
    // Octane's flush of scoped instances leaves it. The transaction
    // listeners were registered on the base application, and must still
    // report to the copy's tracker, or the events would not wait.
    DB::transaction(function (): void {
        Category::create(['name' => 'Boot']);
    });
    $base = Transactions::current();

    Event::fake([CategoriesAttached::class, CategoryCreated::class]);

    lifecycleInSandbox(function () use ($base): void {
        Container::getInstance()->forgetInstance(Transactions::class);
        $this->assertNotSame($base, Transactions::current());

        $post = Post::create();
        $category = Category::create(['name' => 'A']);

        DB::transaction(function () use ($post, $category): void {
            DB::transaction(function () use ($post, $category): void {
                $post->attachCategory($category);
            });

            Event::assertNotDispatched(CategoriesAttached::class);
        });

        Event::assertDispatchedTimes(CategoriesAttached::class, 1);
    }, false);

    // Back on the base application, nothing of the request is left to dispatch.
    DB::transaction(function (): void {
        Category::create(['name' => 'Next']);
    });

    Event::assertDispatchedTimes(CategoriesAttached::class, 1);
    Event::assertDispatchedTimes(CategoryCreated::class, 2);
});

test('consecutive requests get their own tracker', function () {
    $trackers = [];

    for ($i = 0; $i < 2; $i++) {
        lifecycleInSandbox(function () use (&$trackers): void {
            $trackers[] = Transactions::current();
        });
    }

    $this->assertNotSame($trackers[0], $trackers[1]);
});

test('an abandoned transaction never dispatches in a later lifecycle', function () {
    Event::fake([CategoryCreated::class]);

    // A job opens a transaction, writes, and dies without closing it; the
    // worker resets the connection before the next job.
    DB::beginTransaction();
    Category::create(['name' => 'Abandoned']);
    DB::connection()->setPdo(DB::connection()->getPdo());
    DB::connection()->getPdo()->rollBack();

    // The next job commits a transaction of its own.
    DB::transaction(function (): void {
        Category::create(['name' => 'Next']);
    });

    Event::assertDispatchedTimes(CategoryCreated::class, 1);
    Event::assertDispatched(CategoryCreated::class, function (CategoryCreated $event): bool {
        return $event->category->name === 'Next';
    });
    $this->assertSame(['Next'], Category::query()->pluck('name')->all());
});

test('a failed operation leaves no suppression or pending event behind', function () {
    Event::fake([CategoriesAttached::class]);
    $post = Post::create();
    $category = Category::create(['name' => 'A']);

    try {
        DB::transaction(function () use ($post, $category): void {
            Category::withoutCategoryEvents(function () use ($post, $category): void {
                $post->attachCategory($category);

                throw new RuntimeException('first');
            });
        });
    } catch (RuntimeException $exception) {
        $this->assertSame('first', $exception->getMessage());
    }

    $post->attachCategory($category);

    Event::assertDispatchedTimes(CategoriesAttached::class, 1);
    $this->assertTrue($post->hasCategory($category));
});

test('configuration changes apply to the next lifecycle at once', function () {
    config(['pharaonic.categories.tables.categories' => 'categories']);
    $first = (new Category)->getTable();

    config(['pharaonic.categories.tables.categories' => 'other_categories']);
    $second = (new Category)->getTable();

    $this->assertSame(['categories', 'other_categories'], [$first, $second]);
});
