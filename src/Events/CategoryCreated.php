<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Events;

use Pharaonic\Laravel\Categories\Models\Category;

/**
 * A category was created: Category::save() of a new category.
 * Dispatched after the outermost transaction commits.
 */
final class CategoryCreated
{
    public function __construct(
        public Category $category
    ) {
    }
}
