<?php

use Tests\Support\TestDatabase;

require __DIR__.'/../vendor/autoload.php';

// Docker sets real environment variables, and Laravel reads those before the values in phpunit.xml.
// Without this, tests started inside the web container would wipe the development database.
(static function (): void {
    $keepDatabase = TestDatabase::isDisposable((string) getenv('DB_DATABASE'));
    $values = [];

    foreach (simplexml_load_file(__DIR__.'/../phpunit.xml')->php->env as $env) {
        $values[(string) $env['name']] = (string) $env['value'];
    }

    if (! $keepDatabase) {
        $values['DB_URL'] = '';
    }

    foreach ($values as $name => $value) {
        if ($keepDatabase && str_starts_with($name, 'DB_')) {
            continue;
        }

        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
})();
