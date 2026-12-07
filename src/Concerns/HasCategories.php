<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Categories\Actions\AttachCategoriesAction;
use Pharaonic\Laravel\Categories\Actions\DetachCategoriesAction;
use Pharaonic\Laravel\Categories\Actions\SetPrimaryCategoryAction;
use Pharaonic\Laravel\Categories\Actions\SyncCategoriesAction;
use Pharaonic\Laravel\Categories\Models\Category;
use Pharaonic\Laravel\Categories\Relations\CategoriesMorphToMany;
use Pharaonic\Laravel\Categories\Support\CategorizableLinks;
use Pharaonic\Laravel\Categories\Support\CategoryResolver;
use Pharaonic\Laravel\Categories\Support\CategoryScopes;
use Pharaonic\Laravel\Categories\Support\CategoryTypes;
use Pharaonic\Laravel\Categories\Support\ModelResolver;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;

/**
 * Categories for an Eloquent model.
 *
 * Categories are given as Category models or their keys (an integer or a
 * string of digits for integer keys, a UUID or ULID string for those key
 * types), alone or in arrays and collections. Names and slugs are never read
 * as categories: names repeat across the tree.
 *
 * Writes refuse a category that does not exist (ModelNotFoundException);
 * reads and scopes simply do not match it.
 *
 * @mixin Model
 */
trait HasCategories
{
    /**
     * Detach the categories of a deleted model, as pharaonic.categories.cleanup_on_* say.
     */
    public static function bootHasCategories(): void
    {
        static::deleted(static function (Model $model): void {
            $soft = method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting();
            $key = $soft ? 'cleanup_on_soft_delete' : 'cleanup_on_force_delete';

            if (! (bool) config('pharaonic.categories.'.$key, ! $soft)) {
                return;
            }

            $copy = clone $model;
            $copy->exists = true;
            [$type, $id] = CategorizableLinks::morph($copy);

            ModelResolver::categorizable()->newQuery()->toBase()
                ->where('categorizable_type', $type)
                ->where('categorizable_id', $id)
                ->delete();
        });
    }

    /**
     * The model's categories, in the model's order (position, then when
     * attached), with the link's position and is_primary on `pivot`.
     *
     * @return CategoriesMorphToMany<Category, $this>
     */
    public function categories(): CategoriesMorphToMany
    {
        $category = ModelResolver::category();
        $categorizable = ModelResolver::categorizable();
        $table = $categorizable->getTable();

        $relation = new CategoriesMorphToMany(
            $category->newQuery(),
            $this,
            'categorizable',
            $table,
            'categorizable_id',
            'category_id',
            $this->getKeyName(),
            $category->getKeyName(),
            'categories',
            false
        );

        $relation->using(get_class($categorizable))->withPivot(['id', 'position', 'is_primary'])->withTimestamps();
        $relation->getQuery()->orderBy($table.'.position');
        $relation->getQuery()->orderBy($table.'.id');

        return $relation;
    }

    /**
     * The model's categories of a type (null for untyped categories), from the
     * loaded categories relation, loading it when it is not loaded.
     *
     * @return Collection<int, Category>
     */
    public function categoriesOfType(?string $type): Collection
    {
        $column = CategoryTypes::column($type);

        return new Collection(array_values(array_filter($this->loadedCategories(), static function (Category $category) use ($column): bool {
            return CategoryTypes::of($category) === $column;
        })));
    }

    /**
     * Attach a category. Attaching a category the model has changes nothing.
     *
     * @param  Category|int|string  $category
     */
    public function attachCategory(mixed $category): Category
    {
        $first = $this->attachCategories([$category])->first();
        assert($first instanceof Category);

        return $first;
    }

    /**
     * Attach categories, in the order given, after the model's other
     * categories. Returns the categories given.
     *
     * @return Collection<int, Category>
     */
    public function attachCategories(mixed $categories): Collection
    {
        return new Collection((new AttachCategoriesAction)->handle($this, CategoryResolver::keys($categories)));
    }

    /**
     * Detach a category. True when the model had it.
     *
     * @param  Category|int|string  $category
     */
    public function detachCategory(mixed $category): bool
    {
        return $this->detachCategories([$category]) > 0;
    }

    /**
     * Detach categories. Returns how many the model lost.
     */
    public function detachCategories(mixed $categories): int
    {
        return (new DetachCategoriesAction)->handle($this, CategoryResolver::keys($categories), null);
    }

    /**
     * Make the categories the model's categories within the type (every type
     * when it is omitted): missing ones are attached, the others of the type
     * detached. Every category given must be of the type.
     *
     * @return array{attached: Collection<int, Category>, detached: Collection<int, Category>}
     */
    public function syncCategories(mixed $categories, ?string $type = Category::ANY_TYPE): array
    {
        return (new SyncCategoriesAction)->handle($this, CategoryResolver::keys($categories), CategoryTypes::scope($type));
    }

    /**
     * Detach every category of the type (every category when it is omitted).
     * Returns how many the model lost.
     */
    public function clearCategories(?string $type = Category::ANY_TYPE): int
    {
        return (new DetachCategoriesAction)->handle($this, null, CategoryTypes::scope($type));
    }

    /**
     * Whether the model is in the category, or with $includeDescendants in
     * the category or any category below it.
     *
     * @param  Category|int|string  $category
     */
    public function hasCategory(mixed $category, bool $includeDescendants = false): bool
    {
        return $this->hasAnyCategories([$category], $includeDescendants);
    }

    /**
     * Whether the model is in at least one of the categories. False for an empty list.
     */
    public function hasAnyCategories(mixed $categories, bool $includeDescendants = false): bool
    {
        return $this->inAny(CategoryResolver::keys($categories), $includeDescendants);
    }

    /**
     * Whether the model is in every one of the categories. True for an empty list.
     */
    public function hasAllCategories(mixed $categories, bool $includeDescendants = false): bool
    {
        foreach (CategoryResolver::keys($categories) as $key) {
            if (! $this->inAny([$key], $includeDescendants)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Put the given categories first, in this order; the model's other
     * categories follow in their current order.
     */
    public function reorderCategories(mixed $categories): void
    {
        $order = [];

        foreach (CategoryResolver::keys($categories) as $key) {
            $order[CategoryResolver::keyString($key)] = true;
        }

        $connection = ModelResolver::categorizable()->getConnection();
        $model = $this;

        TransactionRunner::run($connection, static function () use ($connection, $model, $order): void {
            CategorizableLinks::lock($connection, $model);

            $links = CategorizableLinks::current($model);
            $ordered = [];

            foreach (array_keys($order) as $key) {
                if (isset($links[$key])) {
                    $ordered[] = $links[$key];
                    unset($links[$key]);
                }
            }

            $position = 0;

            foreach (array_merge($ordered, array_values($links)) as $link) {
                if ($link['position'] !== ++$position) {
                    ModelResolver::categorizable()->newQuery()->toBase()->where('id', $link['id'])->update(['position' => $position]);
                }
            }
        });

        $this->unsetRelation('categories');
    }

    /**
     * The model's primary category, or null: from the loaded categories
     * relation when it is loaded, from the database otherwise.
     */
    public function primaryCategory(): ?Category
    {
        if ($this->relationLoaded('categories')) {
            foreach ($this->loadedCategories() as $category) {
                $pivot = $category->getRelationValue('pivot');

                if ($pivot instanceof Model && (bool) $pivot->getAttribute('is_primary')) {
                    return $category;
                }
            }

            return null;
        }

        if (! $this->exists) {
            return null;
        }

        $category = $this->categories()->wherePivot('is_primary', '=', true)->first();

        return $category instanceof Category ? $category : null;
    }

    /**
     * Make the category the model's primary category, attaching it when the
     * model does not have it; null clears the primary category. Returns the
     * primary category.
     *
     * @param  Category|int|string|null  $category
     */
    public function setPrimaryCategory(mixed $category): ?Category
    {
        $key = $category === null ? null : CategoryResolver::keys([$category])[0];

        return (new SetPrimaryCategoryAction)->handle($this, $key);
    }

    /**
     * Models in at least one of the categories, or below them with $includeDescendants.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithAnyCategories(Builder $query, mixed $categories, bool $includeDescendants = false): void
    {
        CategoryScopes::withAny($query, $categories, $includeDescendants);
    }

    /**
     * Models in every one of the categories, or below each of them with $includeDescendants.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithAllCategories(Builder $query, mixed $categories, bool $includeDescendants = false): void
    {
        CategoryScopes::withAll($query, $categories, $includeDescendants);
    }

    /**
     * Models in none of the categories, nor below them with $includeDescendants.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithoutCategories(Builder $query, mixed $categories, bool $includeDescendants = false): void
    {
        CategoryScopes::without($query, $categories, $includeDescendants);
    }

    /**
     * Models without any category (of the type).
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithoutAnyCategories(Builder $query, ?string $type = Category::ANY_TYPE): void
    {
        CategoryScopes::withoutAny($query, $type);
    }

    /**
     * Add a `categories_count` column with how many categories (of the type) each model has.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithCategoriesCount(Builder $query, ?string $type = Category::ANY_TYPE): void
    {
        CategoryScopes::withCount($query, $type);
    }

    /**
     * Whether the model is in one of the category keys: from the loaded
     * categories relation when it is loaded (without descendants), from the
     * database otherwise.
     *
     * @param  list<int|string>  $keys
     */
    private function inAny(array $keys, bool $includeDescendants): bool
    {
        if ($keys === [] || ! $this->exists) {
            return false;
        }

        if (! $includeDescendants && $this->relationLoaded('categories')) {
            $wanted = [];

            foreach ($keys as $key) {
                $wanted[CategoryResolver::keyString($key)] = true;
            }

            foreach ($this->loadedCategories() as $category) {
                if (isset($wanted[CategoryResolver::keyString($category->getKey())])) {
                    return true;
                }
            }

            return false;
        }

        return CategoryScopes::has($this, $keys, $includeDescendants);
    }

    /**
     * The categories relation, loaded when it is not.
     *
     * @return list<Category>
     */
    private function loadedCategories(): array
    {
        $categories = $this->getRelationValue('categories');
        $list = [];

        foreach ($categories instanceof Collection ? $categories->all() : [] as $category) {
            if ($category instanceof Category) {
                $list[] = $category;
            }
        }

        return $list;
    }
}
