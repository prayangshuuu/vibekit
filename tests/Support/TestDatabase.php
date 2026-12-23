<?php

namespace Tests\Support;

final class TestDatabase
{
    /**
     * Tests rebuild the whole schema, so they may only use a database made for tests:
     * in-memory SQLite, or one with "test" as a word in its name, such as vibekit_test.
     */
    public static function isDisposable(string $database): bool
    {
        return $database === ':memory:'
            || preg_match('/(^|[_\-.])test(ing)?([_\-.]|$)/i', basename($database)) === 1;
    }
}
