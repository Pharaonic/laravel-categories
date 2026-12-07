<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories;

use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Categories\Console\RepairCategoriesCommand;
use Pharaonic\Laravel\Categories\Support\Transactions;

final class CategoriesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/categories.php', 'pharaonic.categories');

        // The after-commit tracker holds the events of open transactions: one
        // per request or job. scoped() (Laravel 8+) gives Octane and queue
        // workers a fresh one each time; older lines have no Octane, and a
        // queue worker's tracker drops what a failed job left open when the
        // connection's next transaction begins.
        if (method_exists($this->app, 'scoped')) {
            $this->app->scoped(Transactions::class);
        } else {
            $this->app->singleton(Transactions::class);
        }
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'categories');

        // Laravel's own after-commit dispatch starts at 8.19 (ShouldDispatchAfterCommit
        // at 10.30), so the package follows the transactions itself.
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event): void {
            Transactions::current()->began($event);
        });
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event): void {
            Transactions::current()->committed($event);
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
            Transactions::current()->rolledBack($event);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RepairCategoriesCommand::class]);

            $this->publishes([
                __DIR__.'/../config/categories.php' => $this->app->configPath('pharaonic/categories.php'),
            ], ['pharaonic', 'laravel-categories', 'pharaonic-config', 'categories-config']);

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], ['pharaonic', 'laravel-categories', 'pharaonic-migrations', 'categories-migrations']);

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->resourcePath('lang/vendor/categories'),
            ], ['pharaonic', 'laravel-categories', 'pharaonic-translations', 'categories-translations']);
        }
    }
}
