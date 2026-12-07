<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Pharaonic\Laravel\Categories\Models\Categorizable;
use Pharaonic\Laravel\Categories\Models\Category;
use UnexpectedValueException;

/**
 * The configured models, tables, key types and policies, read on every call
 * so a changed configuration applies at once and nothing is kept between
 * requests of a long-running worker.
 *
 * @internal
 */
final class ModelResolver
{
    public const KEY_TYPES = ['integer', 'uuid', 'ulid', 'string'];

    public const CATEGORY_KEY_TYPES = ['integer', 'uuid', 'ulid'];

    public const CHILDREN_ON_DELETE = ['restrict', 'cascade', 'reparent'];

    /**
     * @return class-string<Category>
     */
    public static function categoryClass(): string
    {
        /** @var class-string<Category> */
        return self::modelClass('category', Category::class);
    }

    /**
     * @return class-string<Categorizable>
     */
    public static function categorizableClass(): string
    {
        /** @var class-string<Categorizable> */
        return self::modelClass('categorizable', Categorizable::class);
    }

    public static function category(): Category
    {
        $class = self::categoryClass();

        return new $class;
    }

    /**
     * A query on the category model without its global scopes.
     *
     * @return Builder<Category>
     */
    public static function categoryQuery(): Builder
    {
        return self::category()->newQuery()->withoutGlobalScopes();
    }

    public static function categorizable(): Categorizable
    {
        $class = self::categorizableClass();

        return new $class;
    }

    /**
     * The configured table name, or the default.
     */
    public static function table(string $key, string $default): string
    {
        $table = Config::get('pharaonic.categories.tables.'.$key);

        return is_string($table) && $table !== '' ? $table : $default;
    }

    /**
     * The closure table: one row per ancestor and descendant pair, a category
     * being its own ancestor at depth 0.
     */
    public static function closureTable(): string
    {
        return self::table('category_closure', 'category_closure');
    }

    /**
     * The configured connection name, or null for the default connection.
     */
    public static function connection(): ?string
    {
        $connection = Config::get('pharaonic.categories.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }

    /**
     * How the categorizables table stores the keys of categorized models.
     */
    public static function keyType(): string
    {
        return self::choice('key_type', self::KEY_TYPES, 'integer');
    }

    /**
     * The primary key type of the categories table.
     */
    public static function categoryKeyType(): string
    {
        return self::choice('category_key_type', self::CATEGORY_KEY_TYPES, 'integer');
    }

    /**
     * What deleting a category that has children does: restrict, cascade or reparent.
     */
    public static function childrenOnDelete(): string
    {
        return self::choice('children_on_delete', self::CHILDREN_ON_DELETE, 'restrict');
    }

    /**
     * @param  list<string>  $choices
     */
    private static function choice(string $key, array $choices, string $default): string
    {
        $value = Config::get('pharaonic.categories.'.$key, $default);

        if (! is_string($value) || ! in_array($value, $choices, true)) {
            throw new UnexpectedValueException(MessageFormatter::format('invalid_setting', [
                'setting' => 'pharaonic.categories.'.$key,
                'expected' => implode(', ', $choices),
            ]));
        }

        return $value;
    }

    /**
     * @param  class-string  $base
     * @return class-string
     */
    private static function modelClass(string $key, string $base): string
    {
        $class = Config::get('pharaonic.categories.models.'.$key);

        if ($class === null || $class === '') {
            return $base;
        }

        if (! is_string($class) || ! is_a($class, $base, true)) {
            throw new UnexpectedValueException(MessageFormatter::format('invalid_setting', [
                'setting' => 'pharaonic.categories.models.'.$key,
                'expected' => $base,
            ]));
        }

        return $class;
    }
}
