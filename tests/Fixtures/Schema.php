<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Fixtures;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema as SchemaFacade;

/**
 * The fixture tables. The category tables come from the package migrations.
 */
final class Schema
{
    public static function create(): void
    {
        foreach (['posts', 'videos'] as $name) {
            SchemaFacade::create($name, function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('title')->nullable();
                $table->timestamps();
            });
        }

        SchemaFacade::create('soft_posts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        SchemaFacade::create('uuid_posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('translated_category_translations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('category_id', 64);
            $table->string('locale', 16);
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->unique(['category_id', 'locale']);
        });
    }
}
