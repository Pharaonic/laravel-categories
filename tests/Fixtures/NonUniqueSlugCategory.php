<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Fixtures;

use Pharaonic\Laravel\Categories\Models\Category;

/**
 * A custom category model whose Sluggable options do not make slugs unique.
 */
class NonUniqueSlugCategory extends Category
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function sluggable(): array
    {
        return ['slug' => ['source' => 'name', 'unique' => false]];
    }
}
