<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Pharaonic\Laravel\Categories\Exceptions\RetryableWriteException;
use Throwable;

/**
 * Runs a write in a transaction on the categories connection.
 *
 * When the write opened the transaction, a lost race (deadlock, serialization
 * failure, lock timeout, locked SQLite database, MariaDB error 1020) runs it
 * again, up to ATTEMPTS times in all, with a short growing jittered pause.
 * A slug another writer took first (SLUG_CONFLICT) has its own, much larger
 * budget: each conflict means another writer saved, so the crowd always
 * moves on, but a crowd of writers picking the same slug at once needs about
 * as many rounds as it has writers. The pause is spread wide so the rest stop
 * picking the same next slug. SLUG_ATTEMPTS only stops a runaway loop; a
 * slug refused twice is reported at once by the category.
 * The transaction is opened and closed here rather than with Laravel's
 * transaction(), so every line and nesting level behaves the same. Inside a
 * caller's transaction the write runs once in a savepoint, and a lost race
 * goes to the caller.
 *
 * @internal
 */
final class TransactionRunner
{
    public const ATTEMPTS = 5;

    public const SLUG_ATTEMPTS = 200;

    /**
     * The code of the RetryableWriteException thrown for a slug another
     * writer took first.
     */
    public const SLUG_CONFLICT = 1;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(ConnectionInterface $connection, Closure $callback): mixed
    {
        if ($connection->transactionLevel() > 0) {
            return self::once($connection, $callback);
        }

        $attempt = 1;
        $slugAttempt = 1;

        while (true) {
            try {
                return self::once($connection, $callback);
            } catch (Throwable $exception) {
                if (! self::retries($exception)) {
                    throw $exception;
                }

                if ($exception instanceof RetryableWriteException && $exception->getCode() === self::SLUG_CONFLICT) {
                    if ($slugAttempt++ >= self::SLUG_ATTEMPTS) {
                        throw $exception;
                    }

                    usleep(random_int(1_000, 30_000));

                    continue;
                }

                if ($attempt >= self::ATTEMPTS) {
                    throw $exception;
                }

                usleep(random_int(5_000, 20_000) * $attempt++);
            }
        }
    }

    /**
     * Whether running the write again can succeed.
     */
    public static function retries(Throwable $exception): bool
    {
        return $exception instanceof RetryableWriteException || QueryErrorDetector::isConcurrencyFailure($exception);
    }

    /**
     * Run the callback in a savepoint when a transaction is open, so a refused
     * statement leaves the transaction usable (PostgreSQL aborts it otherwise).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function savepoint(ConnectionInterface $connection, Closure $callback): mixed
    {
        return $connection->transactionLevel() > 0 ? self::once($connection, $callback) : $callback();
    }

    /**
     * Run the callback in a transaction, or a savepoint inside one, once: for
     * writes that change a model's own state, which a second run would not
     * start from.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function once(ConnectionInterface $connection, Closure $callback): mixed
    {
        $level = $connection->transactionLevel();
        $connection->beginTransaction();

        try {
            $result = $callback();
            $connection->commit();
        } catch (Throwable $exception) {
            self::rollBack($connection, $level);

            throw $exception;
        }

        return $result;
    }

    /**
     * Roll back to the level the write started at. MySQL and MariaDB end the
     * whole transaction on a deadlock or a changed record (MariaDB error 1020),
     * so its savepoints are gone: the rest of it is rolled back and the
     * connection's count of open levels reset. Laravel 6 to 8 would otherwise
     * report the missing savepoint instead of the lost race, and keep counting
     * levels that no longer exist. The caller rethrows the original error.
     */
    private static function rollBack(ConnectionInterface $connection, int $level): void
    {
        if (! $connection instanceof Connection) {
            $connection->rollBack();

            return;
        }

        try {
            $connection->rollBack($level);

            return;
        } catch (Throwable $failure) {
            // The savepoint or the transaction is gone; see below.
        }

        $pdo = $connection->getPdo();

        try {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } catch (Throwable $ended) {
            // The database had already ended it.
        }

        // setPdo() resets the count of open levels; the transaction tracker
        // drops the callbacks of the ended levels when the next one begins.
        $connection->setPdo($pdo);
    }
}
