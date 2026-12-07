<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Concerns;

use Pharaonic\Laravel\Categories\Tests\Fixtures\CustomCategorizable;
use Pharaonic\Laravel\Categories\Tests\Fixtures\CustomCategory;

/**
 * Custom category models and table names.
 */
trait UsesCustomModelsAndTables
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.models.category', CustomCategory::class);
        $config->set('pharaonic.categories.models.categorizable', CustomCategorizable::class);
        $config->set('pharaonic.categories.tables', [
            'categories' => 'sections',
            'category_closure' => 'section_paths',
            'categorizables' => 'sectionables',
        ]);
    }
}
