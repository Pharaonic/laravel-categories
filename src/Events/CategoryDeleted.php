<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Events;

use Pharaonic\Laravel\Categories\Models\Category;

/**
 * A category was deleted: Category::delete(), once for the category and,
 * with children_on_delete "cascade", once for each category below it, the
 * deepest first.
 * Dispatched after the outermost transaction commits.
 */
final class CategoryDeleted
{
    public function __construct(
        public Category $category
    ) {
    }
}
