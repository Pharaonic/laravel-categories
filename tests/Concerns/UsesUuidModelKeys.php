<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Concerns;

/**
 * UUID keys for categorized models.
 */
trait UsesUuidModelKeys
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.key_type', 'uuid');
    }
}
