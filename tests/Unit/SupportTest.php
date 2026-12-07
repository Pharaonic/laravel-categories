<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Unit;

use Illuminate\Database\QueryException;
use PDOException;
use Pharaonic\Laravel\Categories\Support\KeyGenerator;
use Pharaonic\Laravel\Categories\Support\QueryErrorDetector;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SupportTest extends TestCase
{
    public function test_uuid_keys_are_version_7_and_sort_by_time(): void
    {
        $first = KeyGenerator::uuid();
        usleep(2000);
        $second = KeyGenerator::uuid();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $first);
        $this->assertLessThan(0, strcmp($first, $second));
        $this->assertNotSame(KeyGenerator::uuid(), KeyGenerator::uuid());
    }

    public function test_ulid_keys_are_crockford_base32_and_sort_by_time(): void
    {
        $first = KeyGenerator::ulid();
        usleep(2000);
        $second = KeyGenerator::ulid();

        $this->assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/', $first);
        $this->assertLessThan(0, strcmp($first, $second));
    }

    public function test_keys_made_in_the_same_millisecond_still_sort_in_order(): void
    {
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
    }

    public function test_query_errors_are_classified_from_codes(): void
    {
        $this->assertTrue(QueryErrorDetector::isUniqueViolation($this->error('23505', 7)));
        $this->assertTrue(QueryErrorDetector::isUniqueViolation($this->error('23000', 1062)));
        $this->assertTrue(QueryErrorDetector::isUniqueViolation($this->error('23000', 19, 'UNIQUE constraint failed: categories.slug')));
        $this->assertFalse(QueryErrorDetector::isUniqueViolation($this->error('23000', 19, 'NOT NULL constraint failed: categories.name')));
        $this->assertTrue(QueryErrorDetector::isForeignKeyViolation($this->error('23000', 1452)));
        $this->assertTrue(QueryErrorDetector::isConcurrencyFailure($this->error('40001', 1213)));
        $this->assertTrue(QueryErrorDetector::isConcurrencyFailure($this->error('HY000', 1020)));
        $this->assertTrue(QueryErrorDetector::isConcurrencyFailure($this->error('HY000', 5)));
        $this->assertFalse(QueryErrorDetector::isConcurrencyFailure($this->error('42000', 1305)));
        $this->assertFalse(QueryErrorDetector::isConcurrencyFailure(new RuntimeException('Deadlock found', 40001)));
    }

    public function test_a_binding_that_looks_like_an_error_is_not_read(): void
    {
        $error = $this->queryException('insert into categories (name) values (?)', ['UNIQUE constraint failed'], $this->pdo('23000', 19, 'NOT NULL constraint failed: categories.name'));

        $this->assertFalse(QueryErrorDetector::isUniqueViolation($error));
    }

    private function error(string $state, int $code, string $message = 'error'): QueryException
    {
        return $this->queryException('select 1', [], $this->pdo($state, $code, $message));
    }

    /**
     * Laravel 10 added the connection name as the first argument.
     *
     * @param  array<int, mixed>  $bindings
     */
    private function queryException(string $sql, array $bindings, PDOException $previous): QueryException
    {
        $first = (new \ReflectionMethod(QueryException::class, '__construct'))->getParameters()[0]->getName();

        return $first === 'connectionName'
            ? new QueryException('testing', $sql, $bindings, $previous)
            : new QueryException($sql, $bindings, $previous);
    }

    private function pdo(string $state, int $code, string $message): PDOException
    {
        $exception = new PDOException($message);
        $exception->errorInfo = [$state, $code, $message];

        return $exception;
    }
}
