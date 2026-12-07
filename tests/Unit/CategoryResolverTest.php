<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Tests\Unit;

use InvalidArgumentException;
use Pharaonic\Laravel\Categories\Support\CategoryResolver;
use Pharaonic\Laravel\Categories\Tests\TestCase;

class CategoryResolverTest extends TestCase
{
    public function test_integer_keys_accept_integers_and_strings_of_digits(): void
    {
        $this->assertSame([3, 1], CategoryResolver::keys([3, '1', [3, '3']]));
        $this->assertSame([], CategoryResolver::keys([]));
    }

    public function test_uuid_and_ulid_keys_are_normalized(): void
    {
        config(['pharaonic.categories.category_key_type' => 'uuid']);
        $this->assertSame(['0190f3a4-7b2c-7d3e-8f40-123456789abc'], CategoryResolver::keys(['0190F3A4-7B2C-7D3E-8F40-123456789ABC', '0190f3a4-7b2c-7d3e-8f40-123456789abc']));

        config(['pharaonic.categories.category_key_type' => 'ulid']);
        $this->assertSame(['01J2ZQ7X8Y9Z0A1B2C3D4E5F6G'], CategoryResolver::keys(['01j2zq7x8y9z0a1b2c3d4e5f6g']));
    }

    public function test_a_key_of_another_type_is_refused(): void
    {
        config(['pharaonic.categories.category_key_type' => 'uuid']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('[uuid]');

        CategoryResolver::keys(['01J2ZQ7X8Y9Z0A1B2C3D4E5F6G']);
    }
}
