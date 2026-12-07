<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Events\CategoriesDetached;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\CategorizableLinks;
use Pharaonic\Laravel\Categories\Support\CategoryResolver;
use Pharaonic\Laravel\Categories\Support\EventSwitch;
use Pharaonic\Laravel\Categories\Support\ModelResolver;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;
use Pharaonic\Laravel\Categories\Support\TypedResults;

/**
 * Detach categories from a model: the given ones, or every one of a type.
 * Detaching the primary category leaves the model without one.
 *
 * @internal
 */
final class DetachCategoriesAction
{
    /**
     * @param  list<int|string>|null  $keys  null for every category of the type
     * @param  string|null  $typeColumn  null for every type
     * @return int how many categories the model lost
     */
    public function handle(Model $model, ?array $keys, ?string $typeColumn): int
    {
        if ($keys === []) {
            return 0;
        }

        $connection = ModelResolver::categorizable()->getConnection();

        /** @var list<Category> $detached */
        $detached = TransactionRunner::run($connection, static function () use ($connection, $model, $keys, $typeColumn): array {
            CategorizableLinks::lock($connection, $model);

            return self::write($model, $keys, $typeColumn);
        });

        $model->unsetRelation('categories');

        if ($detached !== []) {
            EventSwitch::dispatch($connection, new CategoriesDetached($model, new Collection($detached)));
        }

        return count($detached);
    }

    /**
     * Delete the links and return their categories, in the model's order.
     * Runs inside a transaction that has locked the model.
     *
     * @param  list<int|string>|null  $keys
     * @return list<Category>
     */
    public static function write(Model $model, ?array $keys, ?string $typeColumn): array
    {
        $links = CategorizableLinks::current($model, $typeColumn);

        if ($keys !== null) {
            $wanted = [];

            foreach ($keys as $key) {
                $wanted[CategoryResolver::keyString($key)] = true;
            }

            $links = array_intersect_key($links, $wanted);
        }

        if ($links === []) {
            return [];
        }

        $categoryKeys = [];
        $ids = [];

        foreach ($links as $link) {
            $categoryKeys[] = $link['category_id'];
            $ids[] = $link['id'];
        }

        $categories = CategoryResolver::byKey(
            TypedResults::get(ModelResolver::categoryQuery()->whereKey($categoryKeys), Category::class)
        );

        CategorizableLinks::delete($ids);

        $detached = [];

        foreach (array_keys($links) as $key) {
            if (isset($categories[$key])) {
                $detached[] = $categories[$key];
            }
        }

        return $detached;
    }
}
