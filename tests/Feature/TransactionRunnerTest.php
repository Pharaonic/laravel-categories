<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Exceptions\RetryableWriteException;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;
use Pharaonic\Laravel\Categories\Tests\Fixtures\NonUniqueSlugCategory;

test('a slug conflict runs again past the other retries', function () {
    $runs = 0;

    $result = TransactionRunner::run(DB::connection(), static function () use (&$runs): string {
        if (++$runs <= TransactionRunner::ATTEMPTS * 2) {
            throw new RetryableWriteException('taken', TransactionRunner::SLUG_CONFLICT);
        }

        return 'saved';
    });

    expect($result)->toBe('saved')
        ->and($runs)->toBe(TransactionRunner::ATTEMPTS * 2 + 1);
});

test('slug conflicts stop after their own budget', function () {
    $runs = 0;

    expect(static function () use (&$runs): void {
        TransactionRunner::run(DB::connection(), static function () use (&$runs): void {
            $runs++;

            throw new RetryableWriteException('taken', TransactionRunner::SLUG_CONFLICT);
        });
    })->toThrow(RetryableWriteException::class);

    expect($runs)->toBe(TransactionRunner::SLUG_ATTEMPTS);
});

test('other lost races keep the shorter budget', function () {
    $runs = 0;

    expect(static function () use (&$runs): void {
        TransactionRunner::run(DB::connection(), static function () use (&$runs): void {
            $runs++;

            throw new RetryableWriteException('changed');
        });
    })->toThrow(RetryableWriteException::class);

    expect($runs)->toBe(TransactionRunner::ATTEMPTS);
});

test('a slug refused twice is reported rather than retried', function () {
    // The model's Sluggable options do not make slugs unique, so every run
    // picks the same taken slug: that is not a race, and the database error
    // reaches the caller.
    NonUniqueSlugCategory::create(['name' => 'Phones']);

    expect(static function (): void {
        NonUniqueSlugCategory::create(['name' => 'Phones']);
    })->toThrow(QueryException::class);

    expect(Category::query()->count())->toBe(1);
});
