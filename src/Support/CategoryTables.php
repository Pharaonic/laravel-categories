<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Database\Schema\ColumnDefinition;
use RuntimeException;

/**
 * Shared pieces of the package migrations.
 *
 * @internal
 */
final class CategoryTables
{
    /**
     * The schema builder of the categories connection.
     */
    public static function schema(): Builder
    {
        return ModelResolver::category()->getConnection()->getSchemaBuilder();
    }

    /**
     * Refuse to create a table that already exists: applications and
     * pharaonic/laravel-categorizable often have a categories table already.
     */
    public static function ensureMissing(string $table): void
    {
        if (self::schema()->hasTable($table)) {
            throw new RuntimeException(MessageFormatter::format('table_exists', ['table' => $table]));
        }
    }

    /**
     * The primary key of the categories table, of the configured type.
     */
    public static function primary(Blueprint $table): void
    {
        if (ModelResolver::categoryKeyType() === 'integer') {
            $table->bigIncrements('id');

            return;
        }

        // An explicit command, not ->primary(): Laravel adds fluent indexes
        // after the other commands, so the key would come after the foreign
        // key of parent_id that references it, which MySQL, MariaDB and
        // PostgreSQL refuse.
        self::key($table, 'id', ModelResolver::categoryKeyType());
        $table->primary('id');
    }

    /**
     * A column holding a category key.
     */
    public static function categoryKey(Blueprint $table, string $column): ColumnDefinition
    {
        return self::key($table, $column, ModelResolver::categoryKeyType());
    }

    /**
     * Add a key column of the given type: integer, uuid, ulid or string.
     */
    public static function key(Blueprint $table, string $column, string $type): ColumnDefinition
    {
        return match ($type) {
            'integer' => $table->unsignedBigInteger($column),
            'uuid' => $table->uuid($column),
            'ulid' => $table->char($column, 26),
            default => self::exact($table->string($column, 64)),
        };
    }

    /**
     * Compare the column byte for byte.
     *
     * MySQL and MariaDB collations ignore case and accents, which would make
     * the slugs "cafe" and "Cafe", or two string keys, the same value. The
     * other drivers already compare exactly.
     */
    public static function exact(ColumnDefinition $column): ColumnDefinition
    {
        $connection = ModelResolver::category()->getConnection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $column;
        }

        $charset = $connection->getConfig('charset');

        return $column->collation((is_string($charset) && $charset !== '' ? $charset : 'utf8mb4').'_bin');
    }
}
