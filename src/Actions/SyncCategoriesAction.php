<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Pharaonic\Laravel\Categories\Events\CategoriesSynced;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Support\CategorizableLinks;
use Pharaonic\Laravel\Categories\Support\CategoryResolver;
use Pharaonic\Laravel\Categories\Support\CategoryTypes;
use Pharaonic\Laravel\Categories\Support\EventSwitch;
use Pharaonic\Laravel\Categories\Support\MessageFormatter;
use Pharaonic\Laravel\Categories\Support\ModelResolver;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;

/**
 * Make the given categories a model's categories within a type (every type
 * when it is null): the missing ones are attached after the others, the
 * others of the type detached. Kept categories keep their place, and the
 * primary category stays primary while the model keeps it.
 *
 * @internal
 */
final class SyncCategoriesAction
{
    /**
     * @param  list<int|string>  $keys
     * @return array{attached: Collection<int, Category>, detached: Collection<int, Category>}
     *
     * @throws InvalidArgumentException when a category is not of the type
     */
    public function handle(Model $model, array $keys, ?string $typeColumn): array
    {
        $connection = ModelResolver::categorizable()->getConnection();

        /** @var array{0: list<Category>, 1: list<Category>} $result */
        $result = TransactionRunner::run($connection, static function () use ($connection, $model, $keys, $typeColumn): array {
            CategorizableLinks::lock($connection, $model);

            $categories = CategoryResolver::findOrFail($keys);
            $kept = [];

            foreach ($categories as $category) {
                if ($typeColumn !== null && CategoryTypes::of($category) !== $typeColumn) {
                    throw new InvalidArgumentException(MessageFormatter::format('type_mismatch', [
                        'category' => CategoryResolver::keyString($category->getKey()),
                        'type' => CategoryTypes::fromColumn($typeColumn) ?? 'null',
                    ]));
                }

                $kept[CategoryResolver::keyString($category->getKey())] = true;
            }

            $obsolete = [];

            foreach (CategorizableLinks::current($model, $typeColumn) as $key => $link) {
                if (! isset($kept[$key])) {
                    $obsolete[] = $link['category_id'];
                }
            }

            $detached = $obsolete === [] ? [] : DetachCategoriesAction::write($model, $obsolete, $typeColumn);

            return [AttachCategoriesAction::write($model, $categories), $detached];
        });

        [$attached, $detached] = $result;

        $model->unsetRelation('categories');

        if ($attached !== [] || $detached !== []) {
            EventSwitch::dispatch($connection, new CategoriesSynced($model, new Collection($attached), new Collection($detached)));
        }

        return ['attached' => new Collection($attached), 'detached' => new Collection($detached)];
    }
}
