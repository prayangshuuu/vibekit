<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

class TestDatabaseTest extends TestCase
{
    #[TestWith([':memory:', true])]
    #[TestWith(['vibekit_test', true])]
    #[TestWith(['/tmp/testing.sqlite', true])]
    #[TestWith(['vibekit', false])]
    #[TestWith(['', false])]
    #[TestWith(['/srv/test/production.sqlite', false])]
    #[TestWith(['latest', false])]
    public function test_only_databases_made_for_tests_may_be_erased(string $database, bool $expected): void
    {
        $this->assertSame($expected, TestDatabase::isDisposable($database));
    }
}
