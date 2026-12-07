<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Categories\Events\CategoriesAttached;
use Pharaonic\Laravel\Categories\Events\CategoriesDetached;
use Pharaonic\Laravel\Categories\Events\CategoryCreated;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\Transactions;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;

/*
 * An application's tests that use RefreshDatabase run inside a transaction
 * that never commits; the events still dispatch as if it were not there.
 */

const REFRESH_EVENTS = [CategoryCreated::class, CategoriesAttached::class, CategoriesDetached::class];

test('the test runs inside the refresh database transaction', function () {
    $this->assertSame(1, DB::transactionLevel());
});

test('events dispatch without a transaction of the test', function () {
    Event::fake(REFRESH_EVENTS);
    $post = Post::create();
    $category = Category::create(['name' => 'A']);

    $post->attachCategory($category);
    $post->detachCategory($category);

    Event::assertDispatchedTimes(CategoryCreated::class, 1);
    Event::assertDispatchedTimes(CategoriesAttached::class, 1);
    Event::assertDispatchedTimes(CategoriesDetached::class, 1);
    $this->assertSame(1, DB::transactionLevel());
});

test('a fresh tracker recognizes the test transaction', function () {
    $post = Post::create();
    $category = Category::create(['name' => 'A']);
    $post->attachCategory($category);

    $this->app->forgetInstance(Transactions::class);
    Event::fake(REFRESH_EVENTS);

    $post->detachCategory($category);

    Event::assertDispatchedTimes(CategoriesDetached::class, 1);
});

test('events wait for the outermost commit of the test', function () {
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
});

test('a rolled back transaction of the test dispatches nothing', function () {
    Event::fake(REFRESH_EVENTS);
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
});
