<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Events;

use Pharaonic\Laravel\Categories\Models\Category;

/**
 * A category moved to another parent ($previousParentKey is the key of the
 * parent it left, null for a root): Category::save() with a changed parent_id,
 * Category::moveTo(), and Category::delete() with children_on_delete
 * "reparent", once for each child moved up.
 * Dispatched after the outermost transaction commits.
 */
final class CategoryMoved
{
    public function __construct(
        public Category $category,
        public int|string|null $previousParentKey
    ) {
    }
}
