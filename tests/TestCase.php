<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase as Orchestra;
use Pharaonic\Laravel\Categories\CategoriesServiceProvider;
use Pharaonic\Laravel\Categories\Tests\Fixtures\Schema;
use Pharaonic\Laravel\Sluggable\SluggableServiceProvider;
use Pharaonic\Laravel\Translatable\TranslatableServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetMorphMap();
        $this->freshDatabase();
    }

    protected function tearDown(): void
    {
        $this->resetMorphMap();

        parent::tearDown();
    }

    protected function getPackageProviders($app)
    {
        return [SluggableServiceProvider::class, TranslatableServiceProvider::class, CategoriesServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', self::connection());
        $this->configure($app['config']);
    }

    /**
     * Change the package configuration before the database is migrated.
     *
     * @param  \Illuminate\Contracts\Config\Repository  $config
     */
    protected function configure($config): void
    {
    }

    /**
     * The test database: in-memory SQLite, unless CATEGORIES_DB selects mysql or pgsql.
     *
     * @return array<string, mixed>
     */
    public static function connection(): array
    {
        $env = static function (string $name, string $default): string {
            $value = getenv($name);

            return is_string($value) && $value !== '' ? $value : $default;
        };

        switch ($env('CATEGORIES_DB', 'sqlite')) {
            case 'mysql':
                return [
                    'driver' => 'mysql',
                    'host' => $env('CATEGORIES_DB_HOST', '127.0.0.1'),
                    'port' => $env('CATEGORIES_DB_PORT', '3306'),
                    'database' => $env('CATEGORIES_DB_DATABASE', 'categories'),
                    'username' => $env('CATEGORIES_DB_USERNAME', 'root'),
                    'password' => $env('CATEGORIES_DB_PASSWORD', ''),
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci',
                    'prefix' => '',
                    'strict' => true,
                    'engine' => null,
                ];
            case 'pgsql':
                return [
                    'driver' => 'pgsql',
                    'host' => $env('CATEGORIES_DB_HOST', '127.0.0.1'),
                    'port' => $env('CATEGORIES_DB_PORT', '5432'),
                    'database' => $env('CATEGORIES_DB_DATABASE', 'categories'),
                    'username' => $env('CATEGORIES_DB_USERNAME', 'postgres'),
                    'password' => $env('CATEGORIES_DB_PASSWORD', ''),
                    'charset' => 'utf8',
                    'prefix' => '',
                    'schema' => 'public',
                    'sslmode' => 'prefer',
                ];
            default:
                return [
                    'driver' => 'sqlite',
                    'database' => $env('CATEGORIES_DB_DATABASE', ':memory:'),
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ];
        }
    }

    /**
     * Drop every table, run the package migrations, and create the fixture tables.
     */
    protected function freshDatabase(): void
    {
        $this->app->make(Kernel::class)->call('migrate:fresh');

        Schema::create();
    }

    /**
     * Move the tests to a database other processes can open: a SQLite file
     * instead of the in-memory database. Returns the environment a worker
     * process needs to open it.
     *
     * @return array<string, string>
     */
    protected function useSharedDatabase(): array
    {
        $variables = ['CATEGORIES_DB', 'CATEGORIES_DB_HOST', 'CATEGORIES_DB_PORT', 'CATEGORIES_DB_DATABASE', 'CATEGORIES_DB_USERNAME', 'CATEGORIES_DB_PASSWORD'];
        $env = [];

        foreach ($variables as $name) {
            $value = getenv($name);

            if (is_string($value) && $value !== '') {
                $env[$name] = $value;
            }
        }

        if ($this->app['config']->get('database.connections.testing.driver') === 'sqlite') {
            $file = tempnam(sys_get_temp_dir(), 'laravel-categories-');
            $this->assertIsString($file);

            $this->app['config']->set('database.connections.testing.database', $file);
            DB::purge('testing');
            $this->freshDatabase();

            $this->beforeApplicationDestroyed(function () use ($file) {
                DB::disconnect('testing');
                @unlink($file);
            });

            $env['CATEGORIES_DB'] = 'sqlite';
            $env['CATEGORIES_DB_DATABASE'] = $file;
        }

        return $env;
    }

    protected function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    private function resetMorphMap(): void
    {
        Relation::$morphMap = [];

        if (method_exists(Relation::class, 'requireMorphMap')) {
            Relation::requireMorphMap(false);
        }
    }
}
