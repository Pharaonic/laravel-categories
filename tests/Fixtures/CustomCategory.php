<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Fixtures;

use Pharaonic\Laravel\Categories\Models\Category;

/**
 * A custom category model, as an application configures it.
 */
class CustomCategory extends Category
{
    public function label(): string
    {
        return strtoupper($this->name);
    }
}
