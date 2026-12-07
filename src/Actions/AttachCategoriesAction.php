<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Events\CategoriesAttached;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\CategorizableLinks;
use Pharaonic\Laravel\Categories\Support\CategoryResolver;
use Pharaonic\Laravel\Categories\Support\EventSwitch;
use Pharaonic\Laravel\Categories\Support\ModelResolver;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;

/**
 * Attach categories to a model, in the order given, after its other
 * categories. A category the model has keeps its place.
 *
 * One transaction: the model's row is locked, the categories read (a missing
 * one refuses the whole call), and the missing links inserted in one statement.
 *
 * @internal
 */
final class AttachCategoriesAction
{
    /**
     * @param  list<int|string>  $keys
     * @return list<Category> the categories given
     */
    public function handle(Model $model, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $connection = ModelResolver::categorizable()->getConnection();

        /** @var array{0: list<Category>, 1: list<Category>} $result */
        $result = TransactionRunner::run($connection, function () use ($connection, $model, $keys): array {
            CategorizableLinks::lock($connection, $model);

            $categories = CategoryResolver::findOrFail($keys);

            return [$categories, self::write($model, $categories)];
        });

        [$categories, $attached] = $result;

        $model->unsetRelation('categories');

        if ($attached !== []) {
            EventSwitch::dispatch($connection, new CategoriesAttached($model, new Collection($attached)));
        }

        return $categories;
    }

    /**
     * Insert the links the model does not have, after its last one. Returns
     * the categories that were new to the model. Runs inside a transaction
     * that has locked the model.
     *
     * @param  list<Category>  $categories
     * @return list<Category>
     */
    public static function write(Model $model, array $categories): array
    {
        [$morphType, $morphKey] = CategorizableLinks::morph($model);
        $links = CategorizableLinks::current($model);
        $now = ModelResolver::categorizable()->freshTimestampString();
        $position = 0;
        $rows = [];
        $attached = [];

        foreach ($links as $link) {
            $position = max($position, $link['position']);
        }

        foreach ($categories as $category) {
            if (isset($links[CategoryResolver::keyString($category->getKey())])) {
                continue;
            }

            $rows[] = [
                'category_id' => $category->getKey(),
                'categorizable_type' => $morphType,
                'categorizable_id' => $morphKey,
                'position' => ++$position,
                'is_primary' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $attached[] = $category;
        }

        CategorizableLinks::insert($rows);

        return $attached;
    }
}
