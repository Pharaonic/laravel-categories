<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Pharaonic\Laravel\Categories\Support\CategoryTables;
use Pharaonic\Laravel\Categories\Support\ModelResolver;

/**
 * One row per categorized model and category. A unique index keeps a category
 * on a model once, and another keeps one primary category per model:
 * is_primary is true or NULL, and NULLs never collide in a unique index.
 */
class CreatePharaonicCategorizablesTable extends Migration
{
    public function up(): void
    {
        $name = ModelResolver::categorizable()->getTable();
        $schema = CategoryTables::schema();
        $sqlServer = $schema->getConnection()->getDriverName() === 'sqlsrv';

        CategoryTables::ensureMissing($name);

        $schema->create($name, function (Blueprint $table) use ($name, $sqlServer) {
            $table->bigIncrements('id');
            CategoryTables::categoryKey($table, 'category_id');
            CategoryTables::exact($table->string('categorizable_type', 191));
            CategoryTables::key($table, 'categorizable_id', ModelResolver::keyType());
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_primary')->nullable();
            $table->timestamps();

            // Also serves "the categories of a model": its first two columns.
            $table->unique(['categorizable_type', 'categorizable_id', 'category_id'], $name.'_unique_link');
            $table->index(['category_id', 'categorizable_type'], $name.'_category_index');

            // SQL Server counts NULLs as equal in a unique index; it gets a filtered index below.
            if (! $sqlServer) {
                $table->unique(['categorizable_type', 'categorizable_id', 'is_primary'], $name.'_primary_unique');
            }

            $table->foreign('category_id', $name.'_category_foreign')
                ->references('id')->on(ModelResolver::category()->getTable())
                ->onDelete('cascade');
        });

        if ($sqlServer) {
            $grammar = $schema->getConnection()->getSchemaGrammar();

            $schema->getConnection()->statement(sprintf(
                'create unique index %s on %s (%s) where %s is not null',
                $grammar->wrap($name.'_primary_unique'),
                $grammar->wrapTable($name),
                $grammar->columnize(['categorizable_type', 'categorizable_id', 'is_primary']),
                $grammar->wrap('is_primary')
            ));
        }
    }

    public function down(): void
    {
        CategoryTables::schema()->dropIfExists(ModelResolver::categorizable()->getTable());
    }
}
