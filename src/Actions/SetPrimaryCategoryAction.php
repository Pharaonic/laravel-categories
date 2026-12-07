<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Events\CategoriesAttached;
use Pharaonic\Laravel\Categories\Events\PrimaryCategoryChanged;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\CategorizableLinks;
use Pharaonic\Laravel\Categories\Support\CategoryResolver;
use Pharaonic\Laravel\Categories\Support\EventSwitch;
use Pharaonic\Laravel\Categories\Support\ModelResolver;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;
use Pharaonic\Laravel\Categories\Support\TypedResults;

/**
 * Make a category the model's primary category, attaching it when the model
 * does not have it, or clear the primary category with null.
 *
 * Under the model's row lock the previous primary is cleared before the new
 * one is set, and the unique (type, id, is_primary) index keeps one primary
 * per model whatever writes run at the same time.
 *
 * @internal
 */
final class SetPrimaryCategoryAction
{
    public function handle(Model $model, int|string|null $key): ?Category
    {
        $connection = ModelResolver::categorizable()->getConnection();

        /** @var array{0: Category|null, 1: Category|null, 2: list<Category>} $result */
        $result = TransactionRunner::run($connection, static function () use ($connection, $model, $key): array {
            CategorizableLinks::lock($connection, $model);

            $category = $key === null ? null : CategoryResolver::findOrFail([$key])[0];
            $attached = $category === null ? [] : AttachCategoriesAction::write($model, [$category]);
            $links = CategorizableLinks::current($model);
            $previous = null;

            foreach ($links as $link) {
                if ($link['primary']) {
                    $previous = $link;
                }
            }

            $wanted = $category === null ? null : $links[CategoryResolver::keyString($category->getKey())];

            if ($previous !== null && $wanted !== null && $previous['id'] === $wanted['id']) {
                return [$category, $category, []];
            }

            $table = ModelResolver::categorizable()->newQuery()->toBase();
            $now = ModelResolver::categorizable()->freshTimestampString();

            if ($previous !== null) {
                (clone $table)->where('id', $previous['id'])->update(['is_primary' => null, 'updated_at' => $now]);
            }

            if ($wanted !== null) {
                (clone $table)->where('id', $wanted['id'])->update(['is_primary' => true, 'updated_at' => $now]);
            }

            $previousCategory = $previous === null ? null : TypedResults::instance(
                ModelResolver::categoryQuery()->whereKey($previous['category_id'])->first(),
                Category::class
            );

            return [$category, $previousCategory, $attached];
        });

        [$category, $previous, $attached] = $result;

        $model->unsetRelation('categories');

        if ($attached !== []) {
            EventSwitch::dispatch($connection, new CategoriesAttached($model, new Collection($attached)));
        }

        if ($category !== $previous) {
            EventSwitch::dispatch($connection, new PrimaryCategoryChanged($model, $category, $previous));
        }

        return $category;
    }
}
