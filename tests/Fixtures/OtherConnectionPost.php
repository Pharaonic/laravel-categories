<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Fixtures;

/**
 * A post stored on the "other" connection, next to the category tables.
 */
class OtherConnectionPost extends Post
{
    protected $connection = 'other';

    protected $table = 'posts';
}
