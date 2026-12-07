<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class TranslatedCategoryTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'translated_category_translations';

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
