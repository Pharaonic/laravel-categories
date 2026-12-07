<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Database connection
    |--------------------------------------------------------------------------
    |
    | The connection of the categories, category closure and categorizables
    | tables. Null uses the application's default connection. A custom model
    | that sets its own $connection keeps it.
    |
    */

    'connection' => null,

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | The models the package reads, writes and returns. Each must be the
    | package model or a subclass of it.
    |
    */

    'models' => [
        'category' => \Pharaonic\Laravel\Categories\Models\Category::class,
        'categorizable' => \Pharaonic\Laravel\Categories\Models\Categorizable::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The package migrations create the tables with these names, and refuse
    | to run over a table that already exists. Changing a name after the
    | migrations ran does not rename the existing table.
    |
    */

    'tables' => [
        'categories' => 'categories',
        'category_closure' => 'category_closure',
        'categorizables' => 'categorizables',
    ],

    /*
    |--------------------------------------------------------------------------
    | Key types
    |--------------------------------------------------------------------------
    |
    | "category_key_type" is the primary key of the categories table: integer,
    | uuid or ulid. "key_type" is the key of the categorized models, as the
    | categorizables table stores it: integer, uuid, ulid or string (up to 64
    | characters, for models with different key types). Both are read by the
    | migrations: choose them before they run.
    |
    */

    'category_key_type' => 'integer',

    'key_type' => 'integer',

    /*
    |--------------------------------------------------------------------------
    | Events
    |--------------------------------------------------------------------------
    |
    | Dispatch the package events. Inside a database transaction they are
    | dispatched once the outermost transaction commits, and never when it
    | rolls back. Category::withoutCategoryEvents() turns them off for one
    | callback.
    |
    */

    'events' => true,

    /*
    |--------------------------------------------------------------------------
    | Slugs
    |--------------------------------------------------------------------------
    |
    | Laravel Sluggable options for the "slug" column of categories: any of
    | separator, on_update, max_length, ascii_only and ascii_lang. Unset
    | options use the pharaonic.sluggable configuration.
    |
    */

    'slug' => [
        'on_update' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Deleting a category with children
    |--------------------------------------------------------------------------
    |
    | restrict: refuse the delete (CategoryTreeException).
    | cascade:  delete every category below it too, with their links.
    | reparent: move its children to its parent, or make them roots.
    |
    */

    'children_on_delete' => 'restrict',

    /*
    |--------------------------------------------------------------------------
    | Clean up on delete
    |--------------------------------------------------------------------------
    |
    | Detach the categories of a categorized model when it is deleted. A soft
    | delete keeps them unless cleanup_on_soft_delete is on, so a restored
    | model keeps its categories. A force delete, or the delete of a model
    | without SoftDeletes, removes them unless cleanup_on_force_delete is off.
    |
    */

    'cleanup_on_soft_delete' => false,

    'cleanup_on_force_delete' => true,

];
