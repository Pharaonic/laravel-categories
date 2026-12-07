<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Pharaonic\Laravel\Categories\Concerns\HasCategories;

class SoftPost extends Model
{
    use HasCategories;
    use SoftDeletes;

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
