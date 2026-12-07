<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use PDOException;
use Throwable;

/**
 * Classifies database errors from the driver's SQLSTATE and error code, never
 * from the message alone, which carries the bindings.
 *
 * @internal
 */
final class QueryErrorDetector
{
    /**
     * Whether a unique index refused the row.
     */
    public static function isUniqueViolation(Throwable $exception): bool
    {
        [$state, $code] = self::codes($exception);

        // PostgreSQL unique_violation; MySQL/MariaDB ER_DUP_ENTRY(_WITH_KEY_NAME);
        // SQL Server duplicate key; SQLite SQLITE_CONSTRAINT_UNIQUE/PRIMARYKEY.
        return $state === '23505'
            || in_array($code, [1062, 1586, 2601, 2627], true)
            || ($state === '23000' && in_array($code, [19, 1555, 2067], true) && self::mentions($exception, 'UNIQUE constraint failed'));
    }

    /**
     * Whether a foreign key refused the row: the category it points to is gone.
     */
    public static function isForeignKeyViolation(Throwable $exception): bool
    {
        [$state, $code] = self::codes($exception);

        // PostgreSQL foreign_key_violation; MySQL/MariaDB ER_NO_REFERENCED_ROW(_2);
        // SQL Server 547; SQLite SQLITE_CONSTRAINT_FOREIGNKEY.
        return $state === '23503'
            || in_array($code, [1216, 1452, 547], true)
            || ($state === '23000' && in_array($code, [19, 787], true) && self::mentions($exception, 'FOREIGN KEY constraint failed'));
    }

    /**
     * Whether the statement lost a race that running the transaction again can
     * win: a deadlock, a serialization failure, a lock wait timeout, a locked
     * SQLite database, or MariaDB's "Record has changed since last read".
     */
    public static function isConcurrencyFailure(Throwable $exception): bool
    {
        [$state, $code] = self::codes($exception);

        if (in_array($state, ['40001', '40P01'], true)) {
            return true;
        }

        // MySQL/MariaDB deadlock and lock wait timeout; SQL Server deadlock victim.
        if (in_array($code, [1213, 1205], true)) {
            return true;
        }

        // MariaDB 11.6+ snapshot isolation: SQLSTATE HY000, driver code 1020.
        if ($state === 'HY000' && $code === 1020) {
            return true;
        }

        // SQLite SQLITE_BUSY (5) and SQLITE_LOCKED (6).
        return $state === 'HY000' && in_array($code, [5, 6], true);
    }

    /**
     * The SQLSTATE and the driver's own error code of the innermost PDOException.
     *
     * @return array{0: string, 1: int|null}
     */
    private static function codes(Throwable $exception): array
    {
        $pdo = self::driverException($exception);

        // Only the driver says what went wrong; another exception's code means nothing here.
        if ($pdo === null) {
            return ['', null];
        }

        if (! is_array($pdo->errorInfo) || ! isset($pdo->errorInfo[0])) {
            return [(string) $pdo->getCode(), null];
        }

        $state = is_string($pdo->errorInfo[0]) ? $pdo->errorInfo[0] : (string) $pdo->getCode();
        $code = isset($pdo->errorInfo[1]) && is_numeric($pdo->errorInfo[1]) ? (int) $pdo->errorInfo[1] : null;

        return [$state, $code];
    }

    /**
     * Whether the driver's own message mentions the text. Laravel's
     * QueryException message carries the bindings, so only the innermost
     * PDOException, the driver's message, is read.
     */
    private static function mentions(Throwable $exception, string $text): bool
    {
        $pdo = self::driverException($exception);

        return $pdo !== null && str_contains($pdo->getMessage(), $text);
    }

    private static function driverException(Throwable $exception): ?PDOException
    {
        $found = null;
        $current = $exception;

        while ($current !== null) {
            if ($current instanceof PDOException) {
                $found = $current;
            }

            $current = $current->getPrevious();
        }

        return $found;
    }
}
