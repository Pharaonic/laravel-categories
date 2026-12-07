<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Events;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Models\Category;

/**
 * A sync changed a model's categories: syncCategories(). A sync dispatches
 * this event alone, never CategoriesAttached or CategoriesDetached.
 * Dispatched after the outermost transaction commits.
 */
final class CategoriesSynced
{
    /**
     * @param  Collection<int, Category>  $attached
     * @param  Collection<int, Category>  $detached
     */
    public function __construct(
        public Model $model,
        public Collection $attached,
        public Collection $detached
    ) {
    }
}
