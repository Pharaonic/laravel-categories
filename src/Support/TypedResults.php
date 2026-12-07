<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Typed reads of what the query builder, Eloquent and the container return,
 * whose return types are loose and differ between Laravel versions.
 *
 * @internal
 */
final class TypedResults
{
    /**
     * The model of an Eloquent query.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function model(Builder $query): Model
    {
        return self::instance($query->getModel(), Model::class);
    }

    /**
     * The value as an instance of the class. The container and the query
     * builder type their results differently on each Laravel line; taking
     * mixed here checks them the same way on all of them.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    public static function instance(mixed $value, string $class): object
    {
        if ($value instanceof $class) {
            return $value;
        }

        throw new LogicException(MessageFormatter::format('unexpected_type', ['expected' => $class, 'actual' => get_debug_type($value)]));
    }

    /**
     * A row of a base query.
     */
    public static function row(mixed $row): \stdClass
    {
        return self::instance($row, \stdClass::class);
    }

    /**
     * A model attribute as a string: '' when it is not a scalar.
     */
    public static function string(Model $model, string $key): string
    {
        $value = $model->getAttributes()[$key] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The models an Eloquent query finds.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  class-string<T>  $class
     * @return list<T>
     */
    public static function get(Builder $query, string $class): array
    {
        $models = [];

        // Collection::make() reads every line's return type of get() the same way.
        foreach (Collection::make($query->get())->all() as $model) {
            if ($model instanceof $class) {
                $models[] = $model;
            }
        }

        return $models;
    }
}
