<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;

/**
 * What the package needs to know about a database connection.
 *
 * @internal
 */
final class ConnectionInspector
{
    /**
     * The driver of a connection: sqlite, mysql, pgsql, sqlsrv, or '' when
     * the connection does not say.
     */
    public static function driver(ConnectionInterface $connection): string
    {
        return $connection instanceof Connection ? (string) $connection->getDriverName() : '';
    }

    /**
     * Whether the categorized models' keys are compared as the strings the
     * categorizables table stores (key_type string): PostgreSQL refuses to compare
     * bigint or uuid with varchar, and MySQL and MariaDB compare a varchar
     * with an integer as numbers, so they cannot use the categorizables index.
     */
    public static function castsKeys(ConnectionInterface $connection): bool
    {
        return ModelResolver::keyType() === 'string'
            && in_array(self::driver($connection), ['pgsql', 'mysql', 'mariadb'], true);
    }

    /**
     * A model key column as a string, for castsKeys() connections. MySQL and
     * MariaDB use CONCAT(), which takes the column's collation; CAST(... AS
     * CHAR) takes the connection's and fails when the two differ.
     *
     * @param  string  $wrapped  an identifier the grammar wrapped
     */
    public static function keyAsString(ConnectionInterface $connection, string $wrapped): string
    {
        return self::driver($connection) === 'pgsql' ? 'CAST('.$wrapped.' AS TEXT)' : 'CONCAT('.$wrapped.')';
    }

    /**
     * The configured name of a connection, or '' when it has none.
     */
    public static function name(ConnectionInterface $connection): string
    {
        return $connection instanceof Connection ? (string) $connection->getName() : '';
    }

    /**
     * Whether the connection has the table.
     */
    public static function hasTable(ConnectionInterface $connection, string $table): bool
    {
        return $connection instanceof Connection && $connection->getSchemaBuilder()->hasTable($table);
    }
}
