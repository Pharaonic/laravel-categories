<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Categories\Events\CategoriesAttached;
use Pharaonic\Laravel\Categories\Events\CategoriesDetached;
use Pharaonic\Laravel\Categories\Events\CategoryCreated;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\Transactions;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\TestCase;
use RuntimeException;

/**
 * An application's tests that use RefreshDatabase run inside a transaction
 * that never commits; the events still dispatch as if it were not there.
 */
class RefreshDatabaseEventsTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as openTestTransaction;
    }

    private const EVENTS = [CategoryCreated::class, CategoriesAttached::class, CategoriesDetached::class];

    /**
     * The fixture tables are created before RefreshDatabase opens its
     * transaction, as an application's migrations are.
     */
    public function beginDatabaseTransaction(): void
    {
        parent::freshDatabase();

        $this->openTestTransaction();
    }

    protected function freshDatabase(): void
    {
        // Done before the test transaction began.
    }

    /**
     * Laravel 6 opens no transaction around a test on an in-memory database,
     * so the tests take the path of a conventional one, which it opens.
     */
    protected function usingInMemoryDatabase(): bool
    {
        return false;
    }

    public function test_the_test_runs_inside_the_refresh_database_transaction(): void
    {
        $this->assertSame(1, DB::transactionLevel());
    }

    public function test_events_dispatch_without_a_transaction_of_the_test(): void
    {
        Event::fake(self::EVENTS);
        $post = Post::create();
        $category = Category::create(['name' => 'A']);

        $post->attachCategory($category);
        $post->detachCategory($category);

        Event::assertDispatchedTimes(CategoryCreated::class, 1);
        Event::assertDispatchedTimes(CategoriesAttached::class, 1);
        Event::assertDispatchedTimes(CategoriesDetached::class, 1);
        $this->assertSame(1, DB::transactionLevel());
    }

    public function test_a_fresh_tracker_recognizes_the_test_transaction(): void
    {
        $post = Post::create();
        $category = Category::create(['name' => 'A']);
        $post->attachCategory($category);

        $this->app->forgetInstance(Transactions::class);
        Event::fake(self::EVENTS);

        $post->detachCategory($category);

        Event::assertDispatchedTimes(CategoriesDetached::class, 1);
    }

    public function test_events_wait_for_the_outermost_commit_of_the_test(): void
    {
        $post = Post::create();
        $category = Category::create(['name' => 'A']);
        $levels = [];
        Event::listen(CategoriesAttached::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
        });

        DB::transaction(function () use ($post, $category, &$levels): void {
            DB::transaction(function () use ($post, $category): void {
                $post->attachCategory($category);
            });

            $this->assertSame([], $levels, 'An inner commit must not dispatch.');
        });

        $this->assertSame([1], $levels);
    }

    public function test_a_rolled_back_transaction_of_the_test_dispatches_nothing(): void
    {
        Event::fake(self::EVENTS);
        $post = Post::create();

        try {
            DB::transaction(function () use ($post): void {
                $post->attachCategory(Category::create(['name' => 'A']));

                throw new RuntimeException('roll back');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('roll back', $exception->getMessage());
        }

        $this->assertSame(0, Categorizable::query()->count());
        Event::assertNotDispatched(CategoriesAttached::class);
        Event::assertNotDispatched(CategoryCreated::class);
    }
}
