<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use Pharaonic\Laravel\Categories\Models\Category;
use Stringable;
use Traversable;

/**
 * Turns what callers pass for categories into category keys.
 *
 * A category is a Category model, or its key: an integer, or a string of
 * digits, for integer keys; a UUID or ULID string for those key types. A name
 * or slug is never read as a category: names repeat across the tree. Arrays,
 * collections and other iterables hold any of these.
 *
 * @internal
 */
final class CategoryResolver
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private const ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/i';

    /**
     * The keys of the given categories, without duplicates, in the order given.
     *
     * @return list<int|string>
     *
     * @throws InvalidArgumentException for any other value, or an unsaved category
     */
    public static function keys(mixed $categories): array
    {
        $keys = [];

        foreach (self::flatten($categories) as $value) {
            $key = $value instanceof Category ? self::modelKey($value) : self::key($value);
            $keys[self::keyString($key)] = $key;
        }

        return array_values($keys);
    }

    /**
     * A category key in its stored form.
     *
     * @throws InvalidArgumentException when the value is not a key of the configured type
     */
    public static function key(mixed $value): int|string
    {
        $type = ModelResolver::categoryKeyType();

        if ($type === 'integer') {
            if (is_int($value) && $value > 0) {
                return $value;
            }

            if (is_string($value) && preg_match('/^[1-9][0-9]{0,18}$/', $value) === 1) {
                return (int) $value;
            }
        } elseif (is_string($value) && preg_match($type === 'uuid' ? self::UUID : self::ULID, $value) === 1) {
            return $type === 'uuid' ? strtolower($value) : strtoupper($value);
        }

        throw new InvalidArgumentException(MessageFormatter::format('invalid_category', [
            'type' => is_scalar($value) ? (string) $value : get_debug_type($value),
            'key_type' => $type,
        ]));
    }

    /**
     * The saved categories of the keys, in the order of the keys. A tree
     * write reads them with $current (CategoryTree::current()).
     *
     * @param  list<int|string>  $keys
     * @return list<Category>
     *
     * @throws ModelNotFoundException when a category does not exist
     */
    public static function findOrFail(array $keys, bool $current = false): array
    {
        if ($keys === []) {
            return [];
        }

        $query = ModelResolver::categoryQuery()->whereKey($keys);
        $found = self::byKey(TypedResults::get($current ? CategoryTree::current($query) : $query, Category::class));
        $categories = [];
        $missing = [];

        foreach ($keys as $key) {
            $string = self::keyString($key);

            if (isset($found[$string])) {
                $categories[] = $found[$string];
            } else {
                $missing[] = $key;
            }
        }

        if ($missing !== []) {
            throw (new ModelNotFoundException)->setModel(ModelResolver::categoryClass(), $missing);
        }

        return $categories;
    }

    /**
     * Categories by key string.
     *
     * @param  iterable<Category>  $categories
     * @return array<string, Category>
     */
    public static function byKey(iterable $categories): array
    {
        $map = [];

        foreach ($categories as $category) {
            $map[self::keyString($category->getKey())] = $category;
        }

        return $map;
    }

    /**
     * A key as the string the package compares: UUIDs in lower case, ULIDs in upper case.
     */
    public static function keyString(mixed $key): string
    {
        $string = is_int($key) || is_string($key) || $key instanceof Stringable ? (string) $key : '';

        if (preg_match(self::UUID, $string) === 1) {
            return strtolower($string);
        }

        return preg_match(self::ULID, $string) === 1 ? strtoupper($string) : $string;
    }

    /**
     * The key of a saved category.
     */
    private static function modelKey(Category $category): int|string
    {
        $key = $category->getKey();

        if (! $category->exists || ! (is_int($key) || is_string($key))) {
            throw new InvalidArgumentException(MessageFormatter::format('unsaved_category'));
        }

        return self::key($key);
    }

    /**
     * @return list<mixed>
     */
    private static function flatten(mixed $value): array
    {
        if ($value instanceof Category || ! (is_array($value) || $value instanceof Traversable)) {
            return [$value];
        }

        $items = [];

        foreach ($value as $item) {
            foreach (self::flatten($item) as $flat) {
                $items[] = $flat;
            }
        }

        return $items;
    }
}
