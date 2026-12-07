<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Concerns;

/**
 * UUID keys for categories.
 */
trait UsesUuidCategoryKeys
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.category_key_type', 'uuid');
    }
}
