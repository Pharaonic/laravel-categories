<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;

/**
 * The query scopes of HasCategories. Every scope is an EXISTS or NOT EXISTS
 * subquery on the categorizables table, so scopes combine freely and add no
 * joins or duplicate rows to the outer query. With $includeDescendants a
 * category also matches the models of every category below it, through the
 * closure table.
 *
 * @internal
 */
final class CategoryScopes
{
    /**
     * Models in at least one of the categories. An empty list matches no model.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function withAny(Builder $query, mixed $categories, bool $includeDescendants): void
    {
        $keys = CategoryResolver::keys($categories);

        if ($keys === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereExists(function (QueryBuilder $links) use ($query, $keys, $includeDescendants): void {
            self::in(self::links($links, TypedResults::model($query)), $keys, $includeDescendants);
        });
    }

    /**
     * Models in every one of the categories. An empty list matches every model.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function withAll(Builder $query, mixed $categories, bool $includeDescendants): void
    {
        foreach (CategoryResolver::keys($categories) as $key) {
            $query->whereExists(function (QueryBuilder $links) use ($query, $key, $includeDescendants): void {
                self::in(self::links($links, TypedResults::model($query)), [$key], $includeDescendants);
            });
        }
    }

    /**
     * Models in none of the categories. An empty list excludes no model.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function without(Builder $query, mixed $categories, bool $includeDescendants): void
    {
        $keys = CategoryResolver::keys($categories);

        if ($keys === []) {
            return;
        }

        $query->whereNotExists(function (QueryBuilder $links) use ($query, $keys, $includeDescendants): void {
            self::in(self::links($links, TypedResults::model($query)), $keys, $includeDescendants);
        });
    }

    /**
     * Models without any category (of the type).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function withoutAny(Builder $query, ?string $type): void
    {
        $typeColumn = CategoryTypes::scope($type);

        $query->whereNotExists(function (QueryBuilder $links) use ($query, $typeColumn): void {
            self::links($links, TypedResults::model($query));
            self::ofType($links, $typeColumn);
        });
    }

    /**
     * Add a `categories_count` column: how many categories (of the type) each model has.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function withCount(Builder $query, ?string $type): void
    {
        $typeColumn = CategoryTypes::scope($type);

        $query->withCount(['categories as categories_count' => function (Builder $categories) use ($typeColumn): void {
            if ($typeColumn !== null) {
                $categories->where(TypedResults::model($categories)->qualifyColumn('type'), $typeColumn);
            }
        }]);
    }

    /**
     * Whether the model is in at least one of the categories, read from the database.
     *
     * @param  list<int|string>  $keys
     */
    public static function has(Model $model, array $keys, bool $includeDescendants): bool
    {
        if ($keys === [] || ! $model->exists) {
            return false;
        }

        [$type, $id] = CategorizableLinks::morph($model);
        $table = self::table();

        $query = ModelResolver::categorizable()->newQuery()->toBase()
            ->where($table.'.categorizable_type', $type)
            ->where($table.'.categorizable_id', $id);

        return self::in($query, $keys, $includeDescendants)->exists();
    }

    /**
     * Only links to the categories, or to the categories below them as well.
     *
     * @param  list<int|string>  $keys
     */
    private static function in(QueryBuilder $links, array $keys, bool $includeDescendants): QueryBuilder
    {
        $column = self::table().'.category_id';

        if (! $includeDescendants) {
            return $links->whereIn($column, $keys);
        }

        return $links->whereIn($column, static function (QueryBuilder $closure) use ($keys): void {
            $closure->from(ModelResolver::closureTable())->select('descendant_id')->whereIn('ancestor_id', $keys);
        });
    }

    private static function ofType(QueryBuilder $links, ?string $typeColumn): void
    {
        if ($typeColumn === null) {
            return;
        }

        $category = ModelResolver::category();
        $links->join($category->getTable(), $category->getQualifiedKeyName(), '=', self::table().'.category_id')
            ->where($category->qualifyColumn('type'), $typeColumn);
    }

    /**
     * The categorizables rows of the outer query's model.
     */
    private static function links(QueryBuilder $links, Model $model): QueryBuilder
    {
        $table = self::table();
        $grammar = $links->getGrammar();

        $links->from($table)
            ->select(new Expression('1'))
            ->where($table.'.categorizable_type', $model->getMorphClass());

        if (ConnectionInspector::castsKeys($links->getConnection())) {
            // Identifiers wrapped by the grammar; the key is compared as the stored string.
            /** @var literal-string&non-falsy-string $sql */
            $sql = $grammar->wrap($table.'.categorizable_id').' = '.ConnectionInspector::keyAsString($links->getConnection(), $grammar->wrap($model->getQualifiedKeyName()));
            $links->whereRaw($sql);
        } else {
            $links->whereColumn($table.'.categorizable_id', '=', $model->getQualifiedKeyName());
        }

        return $links;
    }

    private static function table(): string
    {
        return ModelResolver::categorizable()->getTable();
    }
}
