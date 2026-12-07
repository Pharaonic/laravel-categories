<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Exceptions\RetryableWriteException;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;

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
