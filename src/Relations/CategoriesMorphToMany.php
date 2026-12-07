<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Relations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Query\JoinClause;
use Pharaonic\Laravel\Categories\Support\ConnectionInspector;
use Pharaonic\Laravel\Categories\Support\ModelResolver;
use Stringable;

/**
 * The categorizables relation, in both directions.
 *
 * With the "string" key type, categorizable_id is a string column whatever the
 * categorized model's key type is: keys are bound as strings (so MySQL compares
 * strings and uses the index), and on PostgreSQL, which refuses to compare
 * bigint or uuid with varchar, the model key column is cast to text where it
 * is compared with categorizable_id.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends MorphToMany<TRelatedModel, TDeclaringModel>
 *
 * @internal
 */
class CategoriesMorphToMany extends MorphToMany
{
    /**
     * Set the where clause for the relation query.
     *
     * @return $this
     */
    protected function addWhereConstraints()
    {
        if ($this->inverse || ! $this->storesStrings()) {
            return parent::addWhereConstraints();
        }

        $this->query->where($this->getQualifiedForeignPivotKeyName(), '=', self::stringKey($this->parent->getAttribute($this->parentKey)));
        $this->query->where($this->table.'.'.$this->morphType, $this->morphClass);

        return $this;
    }

    /**
     * Keys of the categorized models are bound as strings with the "string" key type.
     *
     * @param  array<int, TDeclaringModel>  $models
     * @param  string|null  $key
     * @return array<mixed>
     */
    protected function getKeys(array $models, $key = null)
    {
        $keys = parent::getKeys($models, $key);

        if ($this->inverse || ! $this->storesStrings()) {
            return $keys;
        }

        return array_values(array_unique(array_map([self::class, 'stringKey'], $keys)));
    }

    /**
     * @param  string  $key
     * @return string
     */
    protected function whereInMethod(Model $model, $key)
    {
        return ! $this->inverse && $this->storesStrings() ? 'whereIn' : parent::whereInMethod($model, $key);
    }

    /**
     * @param  Builder<TRelatedModel>|null  $query
     * @return $this
     */
    protected function performJoin($query = null)
    {
        if (! $this->inverse || ! $this->castsColumns()) {
            return parent::performJoin($query);
        }

        $query = $query ?: $this->query;
        $key = $this->related->getTable().'.'.$this->relatedKey;
        $pivot = $this->getQualifiedRelatedPivotKeyName();

        $query->join($this->table, function (JoinClause $join) use ($key, $pivot): void {
            // Both identifiers are wrapped by the grammar; nothing comes from input.
            /** @var literal-string&non-falsy-string $sql */
            $sql = ConnectionInspector::keyAsString($join->getConnection(), $join->getGrammar()->wrap($key)).' = '.$join->getGrammar()->wrap($pivot);

            $join->whereRaw($sql);
        });

        return $this;
    }

    /**
     * @param  Builder<TRelatedModel>  $query
     * @param  Builder<TDeclaringModel>  $parentQuery
     * @param  array<int, mixed>|mixed  $columns
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        if ($this->inverse || ! $this->castsColumns() || $parentQuery->getQuery()->from == $query->getQuery()->from) {
            return parent::getRelationExistenceQuery($query, $parentQuery, $columns);
        }

        $this->performJoin($query);

        $grammar = $query->getQuery()->getGrammar();

        // Both identifiers are wrapped by the grammar; nothing comes from input.
        /** @var literal-string&non-falsy-string $sql */
        $sql = $grammar->wrap($this->getExistenceCompareKey()).' = '.ConnectionInspector::keyAsString($query->getQuery()->getConnection(), $grammar->wrap($this->getQualifiedParentKeyName()));

        $query->select($columns);
        $query->whereRaw($sql);
        $query->where($this->table.'.'.$this->morphType, $this->morphClass);

        return $query;
    }

    /**
     * The key as the string the categorizables table stores.
     */
    public static function stringKey(mixed $key): string
    {
        return is_int($key) || is_string($key) || $key instanceof Stringable ? (string) $key : '';
    }

    private function storesStrings(): bool
    {
        return ModelResolver::keyType() === 'string';
    }

    private function castsColumns(): bool
    {
        return ConnectionInspector::castsKeys($this->query->getQuery()->getConnection());
    }
}
