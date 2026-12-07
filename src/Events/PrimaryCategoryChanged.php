<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Events;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Models\Category;

/**
 * A model's primary category changed: setPrimaryCategory(). $category is
 * null when the primary was cleared; $previous is null when there was none.
 * Detaching the primary category does not dispatch it.
 * Dispatched after the outermost transaction commits.
 */
final class PrimaryCategoryChanged
{
    public function __construct(
        public Model $model,
        public ?Category $category,
        public ?Category $previous
    ) {
    }
}
