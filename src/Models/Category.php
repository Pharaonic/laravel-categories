<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use LogicException;
use Pharaonic\Laravel\Categories\Events\CategoryCreated;
use Pharaonic\Laravel\Categories\Events\CategoryDeleted;
use Pharaonic\Laravel\Categories\Events\CategoryMoved;
use Pharaonic\Laravel\Categories\Exceptions\CategoryTreeException;
use Pharaonic\Laravel\Categories\Exceptions\RetryableWriteException;
use Pharaonic\Laravel\Categories\Relations\CategoriesMorphToMany;
use Pharaonic\Laravel\Categories\Support\CategoryResolver;
use Pharaonic\Laravel\Categories\Support\CategoryTree;
use Pharaonic\Laravel\Categories\Support\CategoryTypes;
use Pharaonic\Laravel\Categories\Support\EventSwitch;
use Pharaonic\Laravel\Categories\Support\KeyGenerator;
use Pharaonic\Laravel\Categories\Support\MessageFormatter;
use Pharaonic\Laravel\Categories\Support\ModelResolver;
use Pharaonic\Laravel\Categories\Support\QueryErrorDetector;
use Pharaonic\Laravel\Categories\Support\TransactionRunner;
use Pharaonic\Laravel\Categories\Support\TypedResults;
use Pharaonic\Laravel\Sluggable\Sluggable;
use RuntimeException;
use Throwable;

/**
 * A category: a name, an optional type, a parent (none for a root), a
 * position among its siblings, a description, and a slug made by Laravel
 * Sluggable.
 *
 * The tree lives in parent_id and in the closure table, which holds every
 * ancestor of every category. save() and delete() keep both in step, in one
 * transaction, and refuse any change that would break the tree.
 *
 * @property int|string $id
 * @property string|null $type
 * @property int|string|null $parent_id
 * @property int $position
 * @property string $name
 * @property string|null $slug
 * @property string|null $description
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Category extends Model
{
    use Sluggable;

    /**
     * Passed as a type to read, sync or clear categories of every type.
     */
    public const ANY_TYPE = '*';

    public const NAME_LENGTH = 255;

    /**
     * @var array<int, string>
     */
    protected $fillable = ['name', 'type', 'parent_id', 'position', 'description'];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'position' => 'integer',
    ];

    /**
     * The table from pharaonic.categories.tables.categories, unless a subclass sets $table.
     *
     * @return string
     */
    public function getTable()
    {
        return $this->table ?: ModelResolver::table('categories', 'categories');
    }

    /**
     * The connection from pharaonic.categories.connection, unless a subclass sets $connection.
     *
     * @return string|null
     */
    public function getConnectionName()
    {
        // Laravel 13 also allows an enum here; a string set on the model wins.
        return is_string($this->connection) ? $this->connection : ModelResolver::connection();
    }

    /**
     * @return bool
     */
    public function getIncrementing()
    {
        return ModelResolver::categoryKeyType() === 'integer' && $this->incrementing;
    }

    /**
     * @return string
     */
    public function getKeyType()
    {
        return ModelResolver::categoryKeyType() === 'integer' ? $this->keyType : 'string';
    }

    /**
     * parent_id is read as an integer with integer keys, as the key is.
     *
     * @return array<mixed>
     */
    public function getCasts()
    {
        $casts = parent::getCasts();

        if (ModelResolver::categoryKeyType() === 'integer' && ! isset($casts['parent_id'])) {
            $casts['parent_id'] = 'integer';
        }

        return $casts;
    }

    /**
     * Save the category and its place in the tree in one transaction. A new
     * category without a type takes its parent's; a new category, or one
     * whose parent changed, without a position given goes after its siblings.
     *
     * @param  array<string, mixed>  $options
     * @return bool
     *
     * @throws CategoryTreeException for a missing parent, a parent of another type, or a cycle
     */
    public function save(array $options = [])
    {
        /** @var string|null $lostSlug the slug refused in the last run, which a closure below updates */
        $lostSlug = null;

        return (bool) TransactionRunner::run($this->getConnection(), function () use ($options, &$lostSlug): bool {
            return $this->restoringOnFailure(function () use ($options, &$lostSlug): bool {
                try {
                    return (bool) TransactionRunner::once($this->getConnection(), function () use ($options): bool {
                        return $this->performSave($options);
                    });
                } catch (Throwable $exception) {
                    // Sluggable checks the slug with a read, so two writers
                    // can pick the same one; the unique index refuses the
                    // second, which runs again and gets the next slug. A
                    // fresh run sees the winner's slug, so being refused the
                    // same slug twice is not a race (Sluggable set not to
                    // make slugs unique, say): the error goes to the caller.
                    $slug = QueryErrorDetector::isUniqueViolation($exception) ? $this->takenSlug() : null;

                    if ($slug !== null && $slug !== $lostSlug) {
                        $lostSlug = $slug;

                        throw new RetryableWriteException(MessageFormatter::format('concurrent_change'), TransactionRunner::SLUG_CONFLICT, $exception);
                    }

                    throw $exception;
                }
            });
        });
    }

    /**
     * The slug this category was about to be saved with, when another
     * category has it.
     */
    private function takenSlug(): ?string
    {
        $slug = $this->attributes['slug'] ?? null;

        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $query = ModelResolver::categoryQuery()->where('slug', $slug);

        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }

        return CategoryTree::current($query)->limit(1)->pluck('slug')->isNotEmpty() ? $slug : null;
    }

    /**
     * Delete the category, as pharaonic.categories.children_on_delete says
     * for its children: refuse (restrict), delete them all (cascade), or move
     * them to this category's parent (reparent). The category's links to
     * models go with it.
     *
     * @return bool|null
     *
     * @throws CategoryTreeException when the category has children and the policy is "restrict"
     */
    public function delete()
    {
        if (! $this->exists) {
            return null;
        }

        // Thrown when a "deleting" listener cancels the delete, so the
        // children already handled are rolled back with it.
        $cancelled = new class extends RuntimeException {};

        try {
            return (bool) TransactionRunner::run($this->getConnection(), function () use ($cancelled): bool {
                return $this->restoringOnFailure(function () use ($cancelled): bool {
                    return (bool) TransactionRunner::once($this->getConnection(), function () use ($cancelled): bool {
                        return $this->performDelete($cancelled);
                    });
                });
            });
        } catch (RuntimeException $exception) {
            if ($exception === $cancelled) {
                return false;
            }

            throw $exception;
        }
    }

    /**
     * Move the category, with everything below it, under another parent
     * (a model or its key), or make it a root with null. With a position (1 for the first), it takes
     * that place among its new siblings; without one it goes after them.
     *
     * @throws CategoryTreeException for a parent of another type, or a parent below the category
     */
    public function moveTo(Category|int|string|null $parent, ?int $position = null): static
    {
        if ($position !== null && $position < 1) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_position'));
        }

        $parentKey = $parent === null ? null : CategoryResolver::keys([$parent])[0];

        TransactionRunner::run($this->getConnection(), function () use ($parentKey, $position): void {
            $this->restoringOnFailure(function () use ($parentKey, $position): void {
                TransactionRunner::once($this->getConnection(), function () use ($parentKey, $position): void {
                    $this->setAttribute('parent_id', $parentKey);

                    if (! $this->exists || $this->isDirty('parent_id')) {
                        $this->performSave([]);
                    }

                    if ($position !== null) {
                        $this->placeAt($position);
                    }
                });
            });
        });

        return $this;
    }

    /**
     * Whether the category is below the other one, at any depth.
     */
    public function isDescendantOf(Category $other): bool
    {
        return $this->exists && $other->exists && CategoryTree::contains($other->getKey(), $this->getKey());
    }

    /**
     * Laravel Sluggable: the slug column, made from the name.
     *
     * @return array<string, array<string, mixed>>
     */
    public function sluggable(): array
    {
        $options = config('pharaonic.categories.slug', []);
        $options = is_array($options) ? array_intersect_key($options, array_flip([
            'separator', 'on_update', 'max_length', 'ascii_only', 'ascii_lang',
        ])) : [];

        return ['slug' => array_merge($options, ['source' => 'name'])];
    }

    /**
     * The type, or null for an untyped category.
     *
     * @param  string|null  $value
     */
    public function getTypeAttribute(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    public function setTypeAttribute(mixed $value): void
    {
        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_type', [
                'type' => get_debug_type($value),
                'max' => CategoryTypes::LENGTH,
            ]));
        }

        $this->attributes['type'] = CategoryTypes::column($value);
    }

    /**
     * The parent category; none for a root.
     *
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(ModelResolver::categoryClass(), 'parent_id');
    }

    /**
     * The categories directly below, in their order.
     *
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        $children = $this->hasMany(ModelResolver::categoryClass(), 'parent_id');
        self::orderSiblings($children->getQuery());

        return $children;
    }

    /**
     * Every category above, the root first: the breadcrumbs without the category itself.
     *
     * @return BelongsToMany<Category, $this>
     */
    public function ancestors(): BelongsToMany
    {
        $ancestors = $this->closureRelation('descendant_id', 'ancestor_id');
        $ancestors->getQuery()->orderByDesc(ModelResolver::closureTable().'.depth');

        return $ancestors;
    }

    /**
     * Every category below, at any depth: the nearest first, then in sibling order.
     *
     * @return BelongsToMany<Category, $this>
     */
    public function descendants(): BelongsToMany
    {
        $descendants = $this->closureRelation('ancestor_id', 'descendant_id');
        $descendants->getQuery()->orderBy(ModelResolver::closureTable().'.depth');
        self::orderSiblings($descendants->getQuery());

        return $descendants;
    }

    /**
     * The categorizables rows of the category: one per categorized model.
     *
     * @return HasMany<Categorizable, $this>
     */
    public function categorizables(): HasMany
    {
        return $this->hasMany(ModelResolver::categorizableClass(), 'category_id');
    }

    /**
     * The models of one class that are in the category itself (not below it).
     *
     * @param  string  $class  a model class
     * @return CategoriesMorphToMany<Model, $this>
     */
    public function models(string $class): CategoriesMorphToMany
    {
        if (! is_a($class, Model::class, true)) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_model_class', ['class' => $class]));
        }

        $model = new $class;
        $categorizable = ModelResolver::categorizable();

        return (new CategoriesMorphToMany(
            $model->newQuery(),
            $this,
            'categorizable',
            $categorizable->getTable(),
            'category_id',
            'categorizable_id',
            $this->getKeyName(),
            $model->getKeyName(),
            null,
            true
        ))->using(get_class($categorizable))->withPivot(['id', 'position', 'is_primary'])->withTimestamps();
    }

    /**
     * Only categories of the type: null for untyped categories.
     *
     * @param  Builder<Category>  $query
     */
    public function scopeOfType(Builder $query, ?string $type): void
    {
        if ($type !== self::ANY_TYPE) {
            $query->where($query->qualifyColumn('type'), CategoryTypes::column($type));
        }
    }

    /**
     * Only categories without a parent.
     *
     * @param  Builder<Category>  $query
     */
    public function scopeRoots(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('parent_id'));
    }

    /**
     * In sibling order: position, then name, then key.
     *
     * @param  Builder<Category>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        self::orderSiblings($query);
    }

    /**
     * The categories of a type (every type by default) as a tree, read in one
     * query: the roots, in order, each with its `children` relation set, down
     * to the leaves.
     *
     * @return Collection<int, Category>
     */
    public static function tree(?string $type = self::ANY_TYPE): Collection
    {
        $query = ModelResolver::categoryQuery();
        ModelResolver::category()->scopeOfType($query, $type);

        $roots = [];

        // Roots, and categories whose parent the type does not hold.
        foreach (self::assemble($query) as $group) {
            array_push($roots, ...$group);
        }

        return new Collection($roots);
    }

    /**
     * Load everything below the category, in one query: its `children`
     * relation is set, and theirs, down to the leaves. Returns the category.
     */
    public function subtree(): static
    {
        $key = CategoryResolver::keys([$this])[0];
        $query = ModelResolver::categoryQuery();
        $model = TypedResults::model($query);
        $closure = ModelResolver::closureTable();

        $query->join($closure, $closure.'.descendant_id', '=', $model->getQualifiedKeyName())
            ->where($closure.'.ancestor_id', $key)
            ->where($closure.'.depth', '>', 0)
            ->select($model->qualifyColumn('*'));

        $this->setRelation('children', new Collection(self::assemble($query)[CategoryResolver::keyString($key)] ?? []));

        return $this;
    }

    /**
     * Read the categories in sibling order and set the `children` of each.
     * Returns the children of every parent outside the result, by the
     * parent's key (roots under the empty string).
     *
     * @param  Builder<Category>  $query
     * @return array<string, list<Category>>
     */
    private static function assemble(Builder $query): array
    {
        self::orderSiblings($query);

        $nodes = CategoryResolver::byKey(TypedResults::get($query, Category::class));
        $children = [];
        $outside = [];

        foreach ($nodes as $node) {
            $parent = $node->getAttributes()['parent_id'] ?? null;
            $parentKey = $parent === null ? '' : CategoryResolver::keyString($parent);

            if (isset($nodes[$parentKey])) {
                $children[$parentKey][] = $node;
            } else {
                $outside[$parentKey][] = $node;
            }
        }

        foreach ($nodes as $key => $node) {
            $node->setRelation('children', new Collection($children[$key] ?? []));
        }

        return $outside;
    }

    /**
     * Give sibling categories the positions 1, 2, 3, ... in the order given;
     * their other siblings follow in their current order. Categories are
     * given as models or keys.
     *
     * @throws CategoryTreeException when the categories are not siblings
     */
    public static function reorder(mixed $categories): void
    {
        $keys = CategoryResolver::keys($categories);

        if ($keys === []) {
            return;
        }

        $model = ModelResolver::category();

        TransactionRunner::run($model->getConnection(), static function () use ($model, $keys): void {
            $first = CategoryResolver::findOrFail([$keys[0]], true)[0];
            $parent = $first->getAttributes()['parent_id'] ?? null;
            CategoryTree::lockChains($model->getConnection(), [$parent === null ? $keys[0] : CategoryTree::key($parent)]);

            $type = CategoryTypes::of($first);
            $parentString = $parent === null ? null : CategoryResolver::keyString($parent);

            foreach (CategoryResolver::findOrFail($keys, true) as $category) {
                $other = $category->getAttributes()['parent_id'] ?? null;

                if (CategoryTypes::of($category) !== $type || ($other === null ? null : CategoryResolver::keyString($other)) !== $parentString) {
                    throw new CategoryTreeException(MessageFormatter::format('not_siblings'));
                }
            }

            CategoryTree::renumber($type, $parent === null ? null : CategoryTree::key($parent), $keys);
        });
    }

    /**
     * Run the callback without dispatching the package events for the changes
     * it makes, and return its result. Scopes nest, the previous state comes
     * back even when the callback throws, and a change made inside the scope
     * stays silent when its transaction commits later.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutCategoryEvents(callable $callback): mixed
    {
        return EventSwitch::suppress($callback);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function performSave(array $options): bool
    {
        $creating = ! $this->exists;
        $connection = $this->getConnection();

        $this->prepareForSave();

        $moved = $creating || $this->isDirty('parent_id');
        $previousParent = $creating ? null : $this->original['parent_id'] ?? null;
        $parentKey = null;

        if ($moved) {
            $parent = $this->getAttributeFromArray('parent_id');
            $parentKey = $parent === null || $parent === '' ? null : CategoryResolver::key($parent);
            $this->attributes['parent_id'] = $parentKey;

            $locks = $creating ? [] : [CategoryResolver::key($this->getKey())];

            if ($parentKey !== null) {
                $locks[] = $parentKey;
            }

            CategoryTree::lockChains($connection, $locks);

            if ($creating && ! array_key_exists('type', $this->attributes)) {
                $this->attributes['type'] = $this->parentType($parentKey);
            }

            CategoryTree::parent($this, $parentKey);

            $explicit = $creating ? ($this->attributes['position'] ?? null) !== null : $this->isDirty('position');

            if (! $explicit) {
                $this->attributes['position'] = CategoryTree::nextPosition(CategoryTypes::of($this), $parentKey, $creating ? null : $this->getKey());
            }
        }

        if ($creating) {
            $this->attributes['type'] ??= CategoryTypes::UNTYPED;
            $this->prepareForCreate();
        }

        if (! parent::save($options)) {
            return false;
        }

        if ($creating) {
            CategoryTree::insert($this->getKey(), $parentKey);
            EventSwitch::dispatch($connection, new CategoryCreated($this));
        } elseif ($moved) {
            CategoryTree::move($this->getKey(), $parentKey);
            EventSwitch::dispatch($connection, new CategoryMoved($this, $previousParent === null ? null : CategoryTree::key($previousParent)));
        }

        return true;
    }

    private function performDelete(RuntimeException $cancelled): bool
    {
        $connection = $this->getConnection();
        $key = CategoryResolver::key($this->getKey());

        CategoryTree::lockChains($connection, [$key]);

        $row = CategoryTree::current(ModelResolver::categoryQuery()->whereKey($key))->first();

        if (! $row instanceof Category) {
            return false;
        }

        $type = CategoryTypes::of($row);
        $parent = $row->getAttributes()['parent_id'] ?? null;
        $parentKey = $parent === null ? null : CategoryTree::key($parent);
        $children = TypedResults::get(CategoryTree::current(self::orderSiblings(ModelResolver::categoryQuery()->where('parent_id', $key))), Category::class);
        $deleted = [];

        if ($children !== []) {
            switch (ModelResolver::childrenOnDelete()) {
                case 'cascade':
                    $deleted = $this->deleteDescendants($key);

                    break;
                case 'reparent':
                    foreach ($children as $child) {
                        $child->moveUp($parentKey, $type, $key);
                    }

                    break;
                default:
                    throw new CategoryTreeException(MessageFormatter::format('has_children'));
            }
        }

        // The foreign keys cascade too; deleting here also covers SQLite
        // connections that do not enforce them.
        ModelResolver::categorizable()->newQuery()->toBase()->where('category_id', $key)->delete();
        CategoryTree::closure()->where('descendant_id', $key)->orWhere('ancestor_id', $key)->delete();

        if (parent::delete() !== true) {
            throw $cancelled;
        }

        foreach ($deleted as $descendant) {
            EventSwitch::dispatch($connection, new CategoryDeleted($descendant));
        }

        EventSwitch::dispatch($connection, new CategoryDeleted($this));

        return true;
    }

    /**
     * Delete every category below, the deepest first, with their links and
     * closure rows. Returns the deleted categories, the deepest first.
     *
     * @return list<Category>
     */
    private function deleteDescendants(int|string $key): array
    {
        $levels = [];

        foreach (CategoryTree::subtreeRows($key) as [$descendant, $depth]) {
            if ($depth > 0) {
                $levels[$depth][] = $descendant;
            }
        }

        krsort($levels);
        $deleted = [];

        foreach ($levels as $keys) {
            foreach (array_chunk($keys, CategoryTree::CHUNK) as $chunk) {
                $query = CategoryTree::current(ModelResolver::categoryQuery()->whereKey($chunk));
                self::orderSiblings($query);

                foreach (TypedResults::get($query, Category::class) as $category) {
                    $deleted[] = $category;
                }

                ModelResolver::categorizable()->newQuery()->toBase()->whereIn('category_id', $chunk)->delete();
                CategoryTree::closure()->whereIn('descendant_id', $chunk)->delete();
                ModelResolver::category()->newQuery()->toBase()->whereIn(ModelResolver::category()->getKeyName(), $chunk)->delete();
            }
        }

        return $deleted;
    }

    /**
     * Move this child of a deleted category to the deleted category's parent,
     * after the children already there.
     */
    private function moveUp(int|string|null $parentKey, string $type, int|string $previousParent): void
    {
        $position = CategoryTree::nextPosition($type, $parentKey);

        $this->newQuery()->toBase()->where($this->getKeyName(), $this->getKey())
            ->update(['parent_id' => $parentKey, 'position' => $position]);
        CategoryTree::move($this->getKey(), $parentKey);

        $this->attributes['parent_id'] = $parentKey;
        $this->attributes['position'] = $position;
        $this->syncOriginalAttributes(['parent_id', 'position']);

        EventSwitch::dispatch($this->getConnection(), new CategoryMoved($this, $previousParent));
    }

    /**
     * Put the category at a position (1 for the first) among its siblings.
     */
    private function placeAt(int $position): void
    {
        $parent = $this->getAttributes()['parent_id'] ?? null;
        $parentKey = $parent === null ? null : CategoryTree::key($parent);
        $key = CategoryTree::key($this->getKey());
        $keyName = $this->getKeyName();

        CategoryTree::lockChains($this->getConnection(), [$parentKey ?? $key]);

        $siblings = [];

        foreach (CategoryTree::current(CategoryTree::siblingsQuery(CategoryTypes::of($this), $parentKey))->orderBy('position')->orderBy('name')->orderBy($keyName)->pluck($keyName) as $sibling) {
            if (CategoryResolver::keyString($sibling) !== CategoryResolver::keyString($key)) {
                $siblings[] = CategoryTree::key($sibling);
            }
        }

        $index = min($position, count($siblings) + 1) - 1;
        $ordered = [];

        foreach ($siblings as $i => $sibling) {
            if ($i === $index) {
                $ordered[] = $key;
            }

            $ordered[] = $sibling;
        }

        if ($index === count($siblings)) {
            $ordered[] = $key;
        }

        CategoryTree::renumber(CategoryTypes::of($this), $parentKey, $ordered);

        $this->attributes['position'] = $index + 1;
        $this->syncOriginalAttributes(['position']);
    }

    /**
     * The type of a new category's parent, untyped for a root or a parent
     * that does not exist (refused right after).
     */
    private function parentType(int|string|null $parentKey): string
    {
        if ($parentKey === null) {
            return CategoryTypes::UNTYPED;
        }

        $parent = CategoryTree::current(ModelResolver::categoryQuery()->whereKey($parentKey))->first();

        return $parent instanceof Category ? CategoryTypes::of($parent) : CategoryTypes::UNTYPED;
    }

    /**
     * A closure relation from this category: ancestors or descendants, without itself.
     *
     * @return BelongsToMany<Category, $this>
     */
    private function closureRelation(string $from, string $to): BelongsToMany
    {
        $class = ModelResolver::categoryClass();
        $closure = ModelResolver::closureTable();

        $relation = $this->belongsToMany($class, $closure, $from, $to, $this->getKeyName(), (new $class)->getKeyName());
        $relation->withPivot('depth');
        $relation->wherePivot('depth', '>', 0);

        return $relation;
    }

    /**
     * Run a change and, when it fails, put the model back as it was: the
     * transaction undoes the database, but Eloquent has already marked the
     * model saved, and a second run must start from the same state.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function restoringOnFailure(callable $callback)
    {
        $attributes = $this->attributes;
        $original = $this->original;
        $changes = $this->changes;
        $exists = $this->exists;
        $recentlyCreated = $this->wasRecentlyCreated;

        try {
            return $callback();
        } catch (Throwable $exception) {
            $this->attributes = $attributes;
            $this->original = $original;
            $this->changes = $changes;
            $this->exists = $exists;
            $this->wasRecentlyCreated = $recentlyCreated;

            throw $exception;
        }
    }

    private function prepareForCreate(): void
    {
        if ($this->getIncrementing()) {
            return;
        }

        $key = $this->getKey();

        $this->setAttribute($this->getKeyName(), $key === null || $key === ''
            ? (ModelResolver::categoryKeyType() === 'ulid' ? KeyGenerator::ulid() : KeyGenerator::uuid())
            : CategoryResolver::key($key));
    }

    /**
     * Check the name, type and description, and refuse a changed type.
     */
    private function prepareForSave(): void
    {
        if ($this->exists && $this->isDirty('type')) {
            throw new LogicException(MessageFormatter::format('immutable_type'));
        }

        CategoryTypes::validate($this->getAttributeFromArray('type'));

        $name = $this->getAttributeFromArray('name');

        // A translated name leaves the column to the package: the name in the
        // current locale, or the first translation.
        if (($name === null || $name === '') && $this->translates('name')) {
            $name = $this->firstTranslation('name');
        }

        $name = is_string($name) ? trim($name) : '';

        if ($name === '') {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_name'));
        }

        if (mb_strlen($name) > self::NAME_LENGTH) {
            throw new InvalidArgumentException(MessageFormatter::format('name_too_long', ['max' => self::NAME_LENGTH]));
        }

        $this->attributes['name'] = $name;

        $description = $this->getAttributeFromArray('description');

        if ($description !== null && ! is_string($description)) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_description'));
        }
    }

    /**
     * Sort a query of categories in sibling order.
     *
     * @template T of Builder
     *
     * @param  T  $query
     * @return T
     */
    private static function orderSiblings(Builder $query): Builder
    {
        $query->orderBy($query->qualifyColumn('position'))
            ->orderBy($query->qualifyColumn('name'))
            ->orderBy($query->qualifyColumn(TypedResults::model($query)->getKeyName()));

        return $query;
    }

    /**
     * Whether the model translates the field with Laravel Translatable. The
     * package never requires Translatable, so its methods are called by name.
     */
    private function translates(string $field): bool
    {
        if (! method_exists($this, 'getTranslations')) {
            return false;
        }

        try {
            return is_array($this->callTranslatable('getTranslations', [$field]));
        } catch (Throwable $exception) {
            return false;
        }
    }

    /**
     * The field's translation in the current locale, or the first one.
     */
    private function firstTranslation(string $field): ?string
    {
        $locale = config('app.locale');
        $current = is_string($locale) ? $this->callTranslatable('getTranslation', [$field, $locale]) : null;

        if (is_string($current) && trim($current) !== '') {
            return $current;
        }

        $translations = $this->callTranslatable('getTranslations', [$field]);
        $values = is_array($translations) ? $translations : [];
        ksort($values);

        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  list<mixed>  $arguments
     */
    private function callTranslatable(string $method, array $arguments): mixed
    {
        $callback = [$this, $method];

        return is_callable($callback) ? $callback(...$arguments) : null;
    }
}
