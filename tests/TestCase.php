<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\TestDatabase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Runs before RefreshDatabase, so a wrong setup (such as a cached config) stops here and not after a wipe.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $database = (string) DB::connection()->getDatabaseName();
        if (! TestDatabase::isDisposable($database)) {
            throw new RuntimeException(
                "Refusing to run tests against \"{$database}\", because tests erase the database. ".
                'Run "php artisan config:clear", or use a database whose name contains "test".'
            );
        }
    }
}
