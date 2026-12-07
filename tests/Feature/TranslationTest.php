<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Feature;

use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\TranslatedCategory;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class TranslationTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.categories.models.category', TranslatedCategory::class);
        $config->set('app.locale', 'en');
        $config->set('app.fallback_locale', 'en');
    }

    public function test_names_and_descriptions_are_translated(): void
    {
        $category = new TranslatedCategory;
        $category->setTranslation('name', 'en', 'Phones');
        $category->setTranslation('name', 'ar', 'هواتف');
        $category->setTranslation('description', 'ar', 'كل الهواتف');
        $category->save();

        $category = TranslatedCategory::query()->findOrFail($category->getKey());

        $this->assertSame('Phones', $category->getAttributes()['name']);
        $this->assertSame('phones', $category->slug);
        $this->assertSame('هواتف', $category->getTranslation('name', 'ar'));
        $this->assertSame('كل الهواتف', $category->getTranslation('description', 'ar'));

        app()->setLocale('ar');
        $this->assertSame('هواتف', $category->name);
    }

    public function test_the_name_column_takes_the_current_locale_first(): void
    {
        app()->setLocale('ar');

        $category = new TranslatedCategory;
        $category->setTranslation('name', 'en', 'Phones');
        $category->setTranslation('name', 'ar', 'هواتف');
        $category->save();

        $this->assertSame('هواتف', $category->getAttributes()['name']);
    }

    public function test_the_tree_and_links_return_the_custom_model(): void
    {
        $parent = new TranslatedCategory;
        $parent->setTranslation('name', 'en', 'Electronics');
        $parent->save();

        $child = new TranslatedCategory(['parent_id' => $parent->getKey()]);
        $child->setTranslation('name', 'en', 'Phones');
        $child->save();

        $post = Post::create();
        $post->attachCategory($child);

        $this->assertInstanceOf(TranslatedCategory::class, $post->categories->first());
        $this->assertInstanceOf(TranslatedCategory::class, $child->ancestors->first());
        $this->assertInstanceOf(TranslatedCategory::class, TranslatedCategory::tree()->first());
    }
}
