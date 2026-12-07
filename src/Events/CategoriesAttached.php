<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Events;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Models\Category;

/**
 * A model received categories: attachCategory(), attachCategories(), and
 * setPrimaryCategory() with a category the model did not have. $categories
 * holds only the categories that were new to the model.
 * Dispatched after the outermost transaction commits.
 */
final class CategoriesAttached
{
    /**
     * @param  Collection<int, Category>  $categories
     */
    public function __construct(
        public Model $model,
        public Collection $categories
    ) {
    }
}
