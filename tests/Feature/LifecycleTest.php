<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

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
use Pharaonic\Laravel\Categories\Tests\TestCase;
use RuntimeException;

/**
 * Octane and queue workers serve many requests and jobs from one process:
 * nothing one of them leaves behind reaches the next.
 */
class LifecycleTest extends TestCase
{
    public function test_the_transaction_tracker_is_bound_per_lifecycle(): void
    {
        $this->assertTrue($this->app->bound(Transactions::class));
        $this->assertTrue($this->app->isShared(Transactions::class));

        // scoped() exists from Laravel 8; scoped instances are dropped between requests and jobs.
        if (method_exists($this->app, 'forgetScopedInstances')) {
            $first = Transactions::current();
            $this->app->forgetScopedInstances();
            $this->assertNotSame($first, Transactions::current());
        }
    }

    public function test_events_wait_for_the_commit_in_a_per_request_application_copy(): void
    {
        // Octane serves each request from a copy of the booted application and
        // makes it the current container. The tracker is resolved inside it.
        $this->inSandbox(function (): void {
            Event::fake([CategoriesAttached::class]);
            $post = Post::create();
            $category = Category::create(['name' => 'A']);

            DB::transaction(function () use ($post, $category): void {
                $post->attachCategory($category);
                Event::assertNotDispatched(CategoriesAttached::class);
            });

            Event::assertDispatchedTimes(CategoriesAttached::class, 1);
        });
    }

    public function test_the_listeners_and_the_dispatch_share_the_tracker_of_the_request_copy(): void
    {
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

        $this->inSandbox(function () use ($base): void {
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
    }

    public function test_consecutive_requests_get_their_own_tracker(): void
    {
        $trackers = [];

        for ($i = 0; $i < 2; $i++) {
            $this->inSandbox(function () use (&$trackers): void {
                $trackers[] = Transactions::current();
            });
        }

        $this->assertNotSame($trackers[0], $trackers[1]);
    }

    public function test_an_abandoned_transaction_never_dispatches_in_a_later_lifecycle(): void
    {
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
    }

    public function test_a_failed_operation_leaves_no_suppression_or_pending_event_behind(): void
    {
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
    }

    public function test_configuration_changes_apply_to_the_next_lifecycle_at_once(): void
    {
        config(['pharaonic.categories.tables.categories' => 'categories']);
        $first = (new Category)->getTable();

        config(['pharaonic.categories.tables.categories' => 'other_categories']);
        $second = (new Category)->getTable();

        $this->assertSame(['categories', 'other_categories'], [$first, $second]);
    }

    private function inSandbox(callable $callback, bool $freshBase = true): void
    {
        if ($freshBase) {
            $this->app->forgetInstance(Transactions::class);
        }

        $sandbox = clone $this->app;
        $this->assertInstanceOf(Application::class, $sandbox);

        Container::setInstance($sandbox);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($sandbox);

        try {
            $callback();
        } finally {
            Container::setInstance($this->app);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($this->app);
        }
    }
}
