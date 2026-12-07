<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Categories\Exceptions\RetryableWriteException;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class TransactionRunnerTest extends TestCase
{
    public function test_a_slug_conflict_runs_again_past_the_other_retries(): void
    {
        $runs = 0;

        $result = TransactionRunner::run(DB::connection(), static function () use (&$runs): string {
            if (++$runs <= TransactionRunner::ATTEMPTS * 2) {
                throw new RetryableWriteException('taken', TransactionRunner::SLUG_CONFLICT);
            }

            return 'saved';
        });

        $this->assertSame('saved', $result);
        $this->assertSame(TransactionRunner::ATTEMPTS * 2 + 1, $runs);
    }

    public function test_slug_conflicts_stop_after_their_own_budget(): void
    {
        $runs = 0;

        try {
            TransactionRunner::run(DB::connection(), static function () use (&$runs): void {
                $runs++;

                throw new RetryableWriteException('taken', TransactionRunner::SLUG_CONFLICT);
            });
            $this->fail('The slug conflict was not reported.');
        } catch (RetryableWriteException $exception) {
            $this->assertSame(TransactionRunner::SLUG_ATTEMPTS, $runs);
        }
    }

    public function test_other_lost_races_keep_the_shorter_budget(): void
    {
        $runs = 0;

        try {
            TransactionRunner::run(DB::connection(), static function () use (&$runs): void {
                $runs++;

                throw new RetryableWriteException('changed');
            });
            $this->fail('The lost race was not reported.');
        } catch (RetryableWriteException $exception) {
            $this->assertSame(TransactionRunner::ATTEMPTS, $runs);
        }
    }
}
