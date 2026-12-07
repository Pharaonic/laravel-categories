<?php

declare(strict_types=1);

use Pharaonic\Laravel\Categories\Support\CategoryResolver;

test('integer keys accept integers and strings of digits', function () {
    $this->assertSame([3, 1], CategoryResolver::keys([3, '1', [3, '3']]));
    $this->assertSame([], CategoryResolver::keys([]));
});

test('uuid and ulid keys are normalized', function () {
    config(['pharaonic.categories.category_key_type' => 'uuid']);
    $this->assertSame(['0190f3a4-7b2c-7d3e-8f40-123456789abc'], CategoryResolver::keys(['0190F3A4-7B2C-7D3E-8F40-123456789ABC', '0190f3a4-7b2c-7d3e-8f40-123456789abc']));

    config(['pharaonic.categories.category_key_type' => 'ulid']);
    $this->assertSame(['01J2ZQ7X8Y9Z0A1B2C3D4E5F6G'], CategoryResolver::keys(['01j2zq7x8y9z0a1b2c3d4e5f6g']));
});

test('a key of another type is refused', function () {
    config(['pharaonic.categories.category_key_type' => 'uuid']);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('[uuid]');

    CategoryResolver::keys(['01J2ZQ7X8Y9Z0A1B2C3D4E5F6G']);
});
