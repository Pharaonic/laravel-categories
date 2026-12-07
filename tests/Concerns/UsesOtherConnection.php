<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * The package tables on another connection, with the posts table there too.
 */
trait UsesOtherConnection
{
    protected function configure($config): void
    {
        $config->set('database.connections.other', self::connection());
        $config->set('pharaonic.categories.connection', 'other');
    }

    protected function freshDatabase(): void
    {
        parent::freshDatabase();

        $schema = DB::connection('other')->getSchemaBuilder();

        // On MySQL, MariaDB and PostgreSQL both connections open the same database.
        if (! $schema->hasTable('posts')) {
            $schema->create('posts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('title')->nullable();
                $table->timestamps();
            });
        }
    }
}
