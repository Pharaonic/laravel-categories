<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Concerns;

/**
 * String keys for categorized models.
 */
trait UsesStringModelKeys
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.key_type', 'string');
    }
}
