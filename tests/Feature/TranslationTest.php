<?php

declare(strict_types=1);

use Pharaonic\Laravel\Categories\Tests\Concerns\UsesTranslatedCategories;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Post;
use Pharaonic\Laravel\Categories\Tests\Fixtures\TranslatedCategory;

uses(UsesTranslatedCategories::class);

test('names and descriptions are translated', function () {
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
});

test('the name column takes the current locale first', function () {
    app()->setLocale('ar');

    $category = new TranslatedCategory;
    $category->setTranslation('name', 'en', 'Phones');
    $category->setTranslation('name', 'ar', 'هواتف');
    $category->save();

    $this->assertSame('هواتف', $category->getAttributes()['name']);
});

test('the tree and links return the custom model', function () {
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
});
