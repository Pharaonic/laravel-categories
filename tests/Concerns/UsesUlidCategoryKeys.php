<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Concerns;

/**
 * ULID keys for categories, with children deleted with their parent.
 */
trait UsesUlidCategoryKeys
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.category_key_type', 'ulid');
        $config->set('pharaonic.categories.children_on_delete', 'cascade');
    }
}
