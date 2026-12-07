<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Pharaonic\Laravel\Categories\Support\CategoryTables;
use Pharaonic\Laravel\Categories\Support\ModelResolver;

/**
 * The categories. Untyped categories store an empty type, never NULL; roots
 * have no parent. The package keeps parent_id and the closure table in step.
 */
class CreatePharaonicCategoriesTable extends Migration
{
    public function up(): void
    {
        $name = ModelResolver::category()->getTable();

        CategoryTables::ensureMissing($name);

        CategoryTables::schema()->create($name, function (Blueprint $table) use ($name) {
            CategoryTables::primary($table);
            CategoryTables::exact($table->string('type', 64)->default(''));
            CategoryTables::categoryKey($table, 'parent_id')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->string('name', 255);
            CategoryTables::exact($table->string('slug', 255)->nullable());
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique('slug', $name.'_slug_unique');
            $table->index(['type', 'parent_id', 'position'], $name.'_siblings_index');
            $table->index('parent_id', $name.'_parent_index');

            // The package deletes or moves children first; the key refuses anything else.
            $table->foreign('parent_id', $name.'_parent_foreign')
                ->references('id')->on($name);
        });
    }

    public function down(): void
    {
        CategoryTables::schema()->dropIfExists(ModelResolver::category()->getTable());
    }
}
