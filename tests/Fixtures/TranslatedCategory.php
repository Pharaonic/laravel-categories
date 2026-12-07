<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Fixtures;

use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Translatable\Translatable;

/**
 * A category model whose name and description are translated with Laravel Translatable.
 */
class TranslatedCategory extends Category
{
    use Translatable;

    /**
     * @var array<int, string>
     */
    protected $translatables = ['name', 'description'];

    /**
     * @return string
     */
    public function getTranslatableModel()
    {
        return TranslatedCategoryTranslation::class;
    }

    /**
     * @return string
     */
    public function getTranslatableTable()
    {
        return 'translated_category_translations';
    }

    /**
     * @return string
     */
    public function getTranslatableField()
    {
        return 'category_id';
    }
}
