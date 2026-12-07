<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Events;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A model lost categories: detachCategory(), detachCategories() and
 * clearCategories(). $categories holds only the categories the model had.
 * Dispatched after the outermost transaction commits.
 */
final class CategoriesDetached
{
    public function __construct(
        public Model $model,
        public Collection $categories
    ) {
    }
}
