<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * Laravel Translatable is a development dependency only: categories work in a
 * process that cannot load any of its classes.
 */

test('categories work without laravel translatable', function () {
    $env = [];

    foreach (['CATEGORIES_DB', 'CATEGORIES_DB_HOST', 'CATEGORIES_DB_PORT', 'CATEGORIES_DB_DATABASE', 'CATEGORIES_DB_USERNAME', 'CATEGORIES_DB_PASSWORD'] as $name) {
        $value = getenv($name);

        if (is_string($value) && $value !== '') {
            $env[$name] = $value;
        }
    }

    $process = new Process([PHP_BINARY, '-d', 'display_errors=stderr', __DIR__.'/../Concurrency/without-translatable.php'], null, $env, null, 60);
    $process->run();

    $this->assertSame('ok', trim($process->getOutput()), $process->getErrorOutput());
});
