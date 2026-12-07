<?php

declare(strict_types=1);

use Pharaonic\Laravel\Categories\Tests\RefreshDatabaseTestCase;
use Pharaonic\Laravel\Categories\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');
uses(RefreshDatabaseTestCase::class)->in('RefreshDatabase');
