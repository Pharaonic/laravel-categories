<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Pharaonic\Laravel\Categories\Support\KeyGenerator;
use Pharaonic\Laravel\Categories\Support\QueryErrorDetector;

function supportError(string $state, int $code, string $message = 'error'): QueryException
{
    return supportQueryException('select 1', [], supportPdo($state, $code, $message));
}

/**
 * Laravel 10 added the connection name as the first argument.
 *
 * @param  array<int, mixed>  $bindings
 */
function supportQueryException(string $sql, array $bindings, PDOException $previous): QueryException
{
    $first = (new \ReflectionMethod(QueryException::class, '__construct'))->getParameters()[0]->getName();

    return $first === 'connectionName'
        ? new QueryException('testing', $sql, $bindings, $previous)
        : new QueryException($sql, $bindings, $previous);
}

function supportPdo(string $state, int $code, string $message): PDOException
{
    $exception = new PDOException($message);
    $exception->errorInfo = [$state, $code, $message];

    return $exception;
}

test('uuid keys are version 7 and sort by time', function () {
    $first = KeyGenerator::uuid();
    usleep(2000);
    $second = KeyGenerator::uuid();

    $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $first);
    $this->assertLessThan(0, strcmp($first, $second));
    $this->assertNotSame(KeyGenerator::uuid(), KeyGenerator::uuid());
});

test('ulid keys are crockford base32 and sort by time', function () {
    $first = KeyGenerator::ulid();
    usleep(2000);
    $second = KeyGenerator::ulid();

    $this->assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/', $first);
    $this->assertLessThan(0, strcmp($first, $second));
});

test('keys made in the same millisecond still sort in order', function () {
    $uuids = [];
    $ulids = [];

    for ($i = 0; $i < 200; $i++) {
        $uuids[] = KeyGenerator::uuid();
        $ulids[] = KeyGenerator::ulid();
    }

    $sorted = $uuids;
    sort($sorted, SORT_STRING);
    $this->assertSame($uuids, $sorted);

    $sorted = $ulids;
    sort($sorted, SORT_STRING);
    $this->assertSame($ulids, $sorted);
});

test('query errors are classified from codes', function () {
    $this->assertTrue(QueryErrorDetector::isUniqueViolation(supportError('23505', 7)));
    $this->assertTrue(QueryErrorDetector::isUniqueViolation(supportError('23000', 1062)));
    $this->assertTrue(QueryErrorDetector::isUniqueViolation(supportError('23000', 19, 'UNIQUE constraint failed: categories.slug')));
    $this->assertFalse(QueryErrorDetector::isUniqueViolation(supportError('23000', 19, 'NOT NULL constraint failed: categories.name')));
    $this->assertTrue(QueryErrorDetector::isForeignKeyViolation(supportError('23000', 1452)));
    $this->assertTrue(QueryErrorDetector::isConcurrencyFailure(supportError('40001', 1213)));
    $this->assertTrue(QueryErrorDetector::isConcurrencyFailure(supportError('HY000', 1020)));
    $this->assertTrue(QueryErrorDetector::isConcurrencyFailure(supportError('HY000', 5)));
    $this->assertFalse(QueryErrorDetector::isConcurrencyFailure(supportError('42000', 1305)));
    $this->assertFalse(QueryErrorDetector::isConcurrencyFailure(new RuntimeException('Deadlock found', 40001)));
});

test('a binding that looks like an error is not read', function () {
    $error = supportQueryException('insert into categories (name) values (?)', ['UNIQUE constraint failed'], supportPdo('23000', 19, 'NOT NULL constraint failed: categories.name'));

    $this->assertFalse(QueryErrorDetector::isUniqueViolation($error));
});
