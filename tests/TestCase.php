<?php declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;
use STDW\Structure\Schema\Schema;


abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::development();
    }

    protected function tearDown(): void
    {
        Schema::production();

        parent::tearDown();
    }
}
