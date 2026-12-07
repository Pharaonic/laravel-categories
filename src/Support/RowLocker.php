<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Locks the rows a write is about to change.
 *
 * @internal
 */
final class RowLocker
{
    /**
     * Lock the rows a query reads for the rest of the transaction. SQLite has
     * no row locks, so there the transaction takes the database's write lock
     * before it reads: a SQLite transaction that reads before it writes fails
     * ("database is locked") instead of waiting for another writer.
     */
    public static function lock(QueryBuilder $query): void
    {
        self::serialize($query->getConnection());
        $query->lockForUpdate();
    }

    /**
     * On SQLite, take the database's write lock now, when a transaction is
     * open: any write takes it, and this one changes nothing. Other drivers
     * lock rows instead.
     */
    public static function serialize(ConnectionInterface $connection): void
    {
        if (ConnectionInspector::driver($connection) === 'sqlite' && $connection->transactionLevel() > 0) {
            $connection->table(ModelResolver::categorizable()->getTable())->where('id', '<', 0)->delete();
        }
    }
}
