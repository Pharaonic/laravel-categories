<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Concerns;

use Pharaonic\Laravel\Categories\Tests\Fixtures\TranslatedCategory;

/**
 * The translated category model, in English.
 */
trait UsesTranslatedCategories
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.models.category', TranslatedCategory::class);
        $config->set('app.locale', 'en');
        $config->set('app.fallback_locale', 'en');
    }
}
