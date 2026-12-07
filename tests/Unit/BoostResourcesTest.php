<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

const CATEGORIES_BOOST_ROOT = __DIR__.'/../../resources/boost';

test('the guideline exists and names the skill', function () {
    $guideline = (string) file_get_contents(CATEGORIES_BOOST_ROOT.'/guidelines/core.blade.php');

    expect($guideline)->toContain('pharaonic/laravel-categories')
        ->and($guideline)->toContain('categories-development')
        ->and(substr_count($guideline, '@verbatim'))->toBe(substr_count($guideline, '@endverbatim'));
});

test('the guideline renders through blade with its code intact', function () {
    // Boost compiles the guideline with Blade, with the package's provider loaded.
    $rendered = Blade::render((string) file_get_contents(CATEGORIES_BOOST_ROOT.'/guidelines/core.blade.php'));

    expect($rendered)->not->toContain('@verbatim')
        ->and($rendered)->not->toContain('@endverbatim')
        ->and($rendered)->toContain('<code-snippet name="Build a tree and categorize a model" lang="php">')
        ->and($rendered)->toContain("\$phones = Category::create(['name' => 'Phones', 'parent_id' => \$electronics->id]);")
        ->and($rendered)->toContain("Product::withAnyCategories([\$electronics], true)->with('categories')->paginate();")
        ->and($rendered)->toContain('Category::withoutCategoryEvents(fn () => ...)')
        ->and($rendered)->toContain('`categories-development`');
});

test('every skill has frontmatter matching its folder', function () {
    $skills = glob(CATEGORIES_BOOST_ROOT.'/skills/*/SKILL.md') ?: [];
    expect(array_map(fn (string $path): string => basename(dirname($path)), $skills))->toBe(['categories-development']);

    foreach ($skills as $path) {
        $contents = str_replace("\r\n", "\n", (string) file_get_contents($path));
        expect(preg_match('/\A---\n(.*?)\n---\n/s', $contents, $match))->toBe(1);

        $fields = [];

        foreach (explode("\n", $match[1]) as $line) {
            if (preg_match('/^([a-z]+):\s*(.+)$/', $line, $field) === 1) {
                $fields[$field[1]] = $field[2];
            }
        }

        expect($fields['name'] ?? null)->toBe(basename(dirname($path)))
            ->and(trim($fields['description'] ?? ''))->not->toBe('');
    }
});

test('the boost resources ship in the package archive', function () {
    $attributes = (string) file_get_contents(__DIR__.'/../../.gitattributes');

    expect($attributes)->not->toContain('/resources');
});
