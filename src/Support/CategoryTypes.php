<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Support;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Pharaonic\Laravel\Categories\Models\Category;

/**
 * Category types: null (untyped) in the API, the empty string in the type column,
 * so the unique indexes treat untyped categories like any other type. A type is a
 * non-empty string of up to 64 characters, without surrounding spaces, and
 * never "*", which reads, syncs and clears categories of every type.
 *
 * @internal
 */
final class CategoryTypes
{
    public const LENGTH = 64;

    public const UNTYPED = '';

    /**
     * The type column value of a type.
     *
     * @throws InvalidArgumentException for an invalid type, "" or "*"
     */
    public static function column(?string $type): string
    {
        if ($type === null) {
            return self::UNTYPED;
        }

        // The empty string is how untyped categories are stored, never a type given.
        if ($type === self::UNTYPED) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_type', ['type' => $type, 'max' => self::LENGTH]));
        }

        self::validate($type);

        return $type;
    }

    /**
     * The type column value of a type, or null for every type.
     */
    public static function scope(?string $type): ?string
    {
        return $type === Category::ANY_TYPE ? null : self::column($type);
    }

    /**
     * @param  mixed  $type  a stored type column value
     *
     * @throws InvalidArgumentException
     */
    public static function validate(mixed $type): void
    {
        if ($type === null || $type === self::UNTYPED) {
            return;
        }

        if (! is_string($type) || $type === Category::ANY_TYPE || trim($type) !== $type || mb_strlen($type) > self::LENGTH) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_type', [
                'type' => is_string($type) ? $type : get_debug_type($type),
                'max' => self::LENGTH,
            ]));
        }
    }

    /**
     * The API form of a type column value: null for untyped.
     */
    public static function fromColumn(string $type): ?string
    {
        return $type === self::UNTYPED ? null : $type;
    }

    /**
     * The stored type of a category: UNTYPED for an untyped category.
     */
    public static function of(Model $category): string
    {
        $type = $category->getAttributes()['type'] ?? self::UNTYPED;

        return is_string($type) ? $type : self::UNTYPED;
    }
}
