<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;
use Pharaonic\Laravel\Categories\Exceptions\RetryableWriteException;
use Pharaonic\Laravel\Categories\Models\Category;

/**
 * The closure table and the checks that keep the tree a tree.
 *
 * Every tree write (create, move, delete) first locks the category rows of
 * the chains it depends on: the categories it reads the ancestors of, and
 * those ancestors. Two writes that could make a cycle, or build on a chain
 * another write is changing, always share a locked row, so they run one after
 * the other. After the lock the chains are read again; a chain that changed
 * in between makes the write run again (RetryableWriteException).
 *
 * Every read a tree write depends on is a locking read (current()). MySQL and
 * MariaDB run REPEATABLE READ by default: a plain read there returns the
 * snapshot taken at the transaction's first plain read, which may predate
 * the write that held the lock. A locking read returns the committed rows.
 *
 * @internal
 */
final class CategoryTree
{
    public const CHUNK = 500;

    /**
     * Lock the categories and every ancestor of them for the rest of the transaction.
     *
     * @param  list<int|string>  $keys
     *
     * @throws RetryableWriteException when a chain changed before the lock was taken
     */
    public static function lockChains(ConnectionInterface $connection, array $keys): void
    {
        RowLocker::serialize($connection);

        if ($keys === []) {
            return;
        }

        $before = self::chainKeys($keys);
        $category = ModelResolver::category();

        if ($before !== []) {
            $connection->table($category->getTable())
                ->whereIn($category->getKeyName(), array_values($before))
                ->orderBy($category->getKeyName())
                ->lockForUpdate()
                ->pluck($category->getKeyName());
        }

        if (array_keys(self::chainKeys($keys)) !== array_keys($before)) {
            throw new RetryableWriteException(MessageFormatter::format('concurrent_change'));
        }
    }

    /**
     * Check the parent a category is given, and return it: null for a root.
     *
     * @throws CategoryTreeException for a missing parent, a parent of another type, or a cycle
     */
    public static function parent(Category $category, mixed $parentKey): ?Category
    {
        if ($parentKey === null) {
            return null;
        }

        $key = CategoryResolver::key($parentKey);
        $parent = self::current(ModelResolver::categoryQuery()->whereKey($key))->first();

        if (! $parent instanceof Category) {
            throw new CategoryTreeException(MessageFormatter::format('parent_missing', ['parent' => (string) $key]));
        }

        if (CategoryTypes::of($parent) !== CategoryTypes::of($category)) {
            throw new CategoryTreeException(MessageFormatter::format('parent_type'));
        }

        if ($category->exists && self::contains($category->getKey(), $key, true, true)) {
            throw new CategoryTreeException(MessageFormatter::format('cycle'));
        }

        return $parent;
    }

    /**
     * Whether the ancestor has the descendant below it (or is it, with
     * $orSelf). A tree write reads it with $current.
     */
    public static function contains(mixed $ancestor, mixed $descendant, bool $orSelf = false, bool $current = false): bool
    {
        $query = self::closure()
            ->where('ancestor_id', $ancestor)
            ->where('descendant_id', $descendant);

        if (! $orSelf) {
            $query->where('depth', '>', 0);
        }

        if (! $current) {
            return $query->exists();
        }

        // No EXISTS: PostgreSQL refuses FOR UPDATE there.
        return self::current($query)->limit(1)->pluck('depth')->isNotEmpty();
    }

    /**
     * Add the closure rows of a new category: itself, and the parent's chain.
     */
    public static function insert(mixed $key, mixed $parentKey): void
    {
        $rows = [['ancestor_id' => $key, 'descendant_id' => $key, 'depth' => 0]];

        if ($parentKey !== null) {
            foreach (self::ancestorRows($parentKey) as [$ancestor, $depth]) {
                $rows[] = ['ancestor_id' => $ancestor, 'descendant_id' => $key, 'depth' => $depth + 1];
            }
        }

        self::closure()->insert($rows);
    }

    /**
     * Move a category and its subtree under another parent, or make it a root.
     */
    public static function move(mixed $key, mixed $parentKey): void
    {
        $subtree = self::subtreeRows($key);
        $subtreeKeys = array_map(static function (array $row) {
            return $row[0];
        }, $subtree);

        $previous = [];

        foreach (self::ancestorRows($key) as [$ancestor, $depth]) {
            if ($depth > 0) {
                $previous[] = $ancestor;
            }
        }

        if ($previous !== []) {
            foreach (array_chunk($subtreeKeys, self::CHUNK) as $chunk) {
                self::closure()->whereIn('ancestor_id', $previous)->whereIn('descendant_id', $chunk)->delete();
            }
        }

        if ($parentKey === null) {
            return;
        }

        $rows = [];

        foreach (self::ancestorRows($parentKey) as [$ancestor, $ancestorDepth]) {
            foreach ($subtree as [$descendant, $depth]) {
                $rows[] = ['ancestor_id' => $ancestor, 'descendant_id' => $descendant, 'depth' => $ancestorDepth + $depth + 1];
            }
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            self::closure()->insert($chunk);
        }
    }

    /**
     * The ancestors of a category with their distance, itself included at 0.
     *
     * @return list<array{0: int|string, 1: int}>
     */
    public static function ancestorRows(mixed $key): array
    {
        $rows = [];

        foreach (self::current(self::closure()->where('descendant_id', $key))->orderBy('depth')->get(['ancestor_id', 'depth']) as $row) {
            $row = (array) $row;
            $rows[] = [self::key($row['ancestor_id']), self::int($row['depth'])];
        }

        return $rows;
    }

    /**
     * The categories below a category with their distance, itself included
     * at 0, the nearest first.
     *
     * @return list<array{0: int|string, 1: int}>
     */
    public static function subtreeRows(mixed $key): array
    {
        $rows = [];

        foreach (self::current(self::closure()->where('ancestor_id', $key))->orderBy('depth')->get(['descendant_id', 'depth']) as $row) {
            $row = (array) $row;
            $rows[] = [self::key($row['descendant_id']), self::int($row['depth'])];
        }

        return $rows;
    }

    /**
     * The position after the last sibling under a parent (null for roots) in a type.
     */
    public static function nextPosition(string $typeColumn, mixed $parentKey, mixed $except = null): int
    {
        $query = self::siblingsQuery($typeColumn, $parentKey);

        if ($except !== null) {
            $query->where(ModelResolver::category()->getKeyName(), '!=', $except);
        }

        // No MAX(): PostgreSQL refuses FOR UPDATE with an aggregate.
        $max = self::current($query)->orderByDesc('position')->limit(1)->value('position');

        return (is_numeric($max) ? (int) $max : 0) + 1;
    }

    /**
     * Give siblings the positions 1, 2, 3, ...: the given ones first, in
     * that order, then the others in their current order.
     *
     * @param  list<int|string>  $first
     */
    public static function renumber(string $typeColumn, mixed $parentKey, array $first): void
    {
        $category = ModelResolver::category();
        $keyName = $category->getKeyName();
        $current = [];

        $rows = self::current(self::siblingsQuery($typeColumn, $parentKey))
            ->orderBy('position')->orderBy('name')->orderBy($keyName)
            ->get([$keyName, 'position']);

        foreach ($rows as $row) {
            $row = (array) $row;
            $current[CategoryResolver::keyString($row[$keyName])] = [self::key($row[$keyName]), self::int($row['position'])];
        }

        $ordered = [];

        foreach ($first as $key) {
            $string = CategoryResolver::keyString($key);

            if (isset($current[$string])) {
                $ordered[] = $current[$string];
                unset($current[$string]);
            }
        }

        $position = 0;

        foreach (array_merge($ordered, array_values($current)) as [$key, $old]) {
            if ($old !== ++$position) {
                $category->newQuery()->toBase()->where($keyName, $key)->update(['position' => $position]);
            }
        }
    }

    /**
     * Make a read of a tree write return the committed rows, not the
     * transaction's snapshot, and lock them until the transaction ends.
     * SQLite has no row locks; its write lock already serializes the writes.
     *
     * @template T of QueryBuilder|EloquentBuilder
     *
     * @param  T  $query
     * @return T
     */
    public static function current(QueryBuilder|EloquentBuilder $query): QueryBuilder|EloquentBuilder
    {
        $query->lockForUpdate();

        return $query;
    }

    /**
     * A query on the closure table.
     */
    public static function closure(): QueryBuilder
    {
        return ModelResolver::category()->getConnection()->table(ModelResolver::closureTable());
    }

    /**
     * The categories under a parent (null for roots) in a type.
     */
    public static function siblingsQuery(string $typeColumn, mixed $parentKey): QueryBuilder
    {
        $query = ModelResolver::category()->newQuery()->toBase()->where('type', $typeColumn);

        return $parentKey === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentKey);
    }

    /**
     * A key read from the database.
     */
    public static function key(mixed $value): int|string
    {
        if (is_int($value)) {
            return $value;
        }

        $string = is_scalar($value) ? (string) $value : '';

        return ModelResolver::categoryKeyType() === 'integer' ? (int) $string : CategoryResolver::keyString($string);
    }

    /**
     * The categories and all their ancestors: [key string => key], sorted.
     *
     * @param  list<int|string>  $keys
     * @return array<string, int|string>
     */
    private static function chainKeys(array $keys): array
    {
        $chain = [];

        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            // No DISTINCT: PostgreSQL refuses it with FOR UPDATE.
            $query = self::current(self::closure()->whereIn('descendant_id', $chunk));

            foreach ($query->pluck('ancestor_id') as $ancestor) {
                $key = self::key($ancestor);
                $chain[CategoryResolver::keyString($key)] = $key;
            }
        }

        ksort($chain, SORT_STRING);

        return $chain;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
