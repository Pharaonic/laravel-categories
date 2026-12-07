<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Pharaonic\Laravel\Categories\Support\CategoryTables;
use Pharaonic\Laravel\Categories\Support\ModelResolver;

/**
 * The closure table: one row for every category and each of its ancestors,
 * and one for the category itself at depth 0.
 */
class CreatePharaonicCategoryClosureTable extends Migration
{
    public function up(): void
    {
        $name = ModelResolver::closureTable();
        $categories = ModelResolver::category()->getTable();

        CategoryTables::ensureMissing($name);

        CategoryTables::schema()->create($name, function (Blueprint $table) use ($name, $categories) {
            CategoryTables::categoryKey($table, 'ancestor_id');
            CategoryTables::categoryKey($table, 'descendant_id');
            $table->unsignedInteger('depth');

            $table->primary(['ancestor_id', 'descendant_id'], $name.'_primary');
            $table->index(['descendant_id', 'depth'], $name.'_descendant_index');

            $table->foreign('ancestor_id', $name.'_ancestor_foreign')
                ->references('id')->on($categories)
                ->onDelete('cascade');
            $table->foreign('descendant_id', $name.'_descendant_foreign')
                ->references('id')->on($categories)
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        CategoryTables::schema()->dropIfExists(ModelResolver::closureTable());
    }
}
