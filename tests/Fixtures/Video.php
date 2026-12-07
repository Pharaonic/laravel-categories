<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Concerns\HasCategories;

class Video extends Model
{
    use HasCategories;

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
