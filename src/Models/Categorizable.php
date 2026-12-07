<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Pharaonic\Laravel\Categories\Support\ModelResolver;

/**
 * One category on one categorized model, with its position among the model's
 * categories and whether it is the model's primary category. The unique
 * (categorizable_type, categorizable_id, category_id) index keeps a category
 * on a model once; the unique (categorizable_type, categorizable_id,
 * is_primary) index keeps one primary category per model, since is_primary
 * is stored as true or NULL.
 *
 * @property int $id
 * @property int|string $category_id
 * @property string $categorizable_type
 * @property int|string $categorizable_id
 * @property int $position
 * @property bool $is_primary
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Categorizable extends MorphPivot
{
    /**
     * @var bool
     */
    public $incrementing = true;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'position' => 'integer',
    ];

    /**
     * The table from pharaonic.categories.tables.categorizables, unless a subclass sets $table.
     *
     * @return string
     */
    public function getTable()
    {
        return $this->table ?: ModelResolver::table('categorizables', 'categorizables');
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
     * Whether the category is the model's primary category. The column holds
     * true or NULL, so the unique index allows one primary per model.
     */
    public function getIsPrimaryAttribute(mixed $value): bool
    {
        return $value !== null && (bool) $value;
    }

    /**
     * The category.
     *
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ModelResolver::categoryClass(), 'category_id');
    }

    /**
     * The categorized model.
     *
     * @return MorphTo<Model, $this>
     */
    public function categorizable(): MorphTo
    {
        return $this->morphTo('categorizable', 'categorizable_type', 'categorizable_id');
    }
}
