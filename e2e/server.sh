#!/usr/bin/env bash
# Starts the app for the browser tests, on a fresh SQLite database of its own.
set -euo pipefail

PORT="${1:?port}"
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [ -f bootstrap/cache/config.php ]; then
    echo "Refusing to start: a cached config would point these tests at your real database. Run: php artisan config:clear" >&2
    exit 1
fi
[ -f public/build/manifest.json ] || { echo "Run 'npm run build' first." >&2; exit 1; }

# Logs, cache and database all live here, apart from your own, and start empty.
STORAGE="$PWD/storage/framework/testing/e2e"
rm -rf "$STORAGE"
mkdir -p "$STORAGE"/{app,logs,framework/{cache/data,sessions,views}}
DATABASE="$STORAGE/database.sqlite"
php -r '(new PDO("sqlite:".$argv[1]))->exec("PRAGMA journal_mode=WAL");' "$DATABASE"

export LARAVEL_STORAGE_PATH="$STORAGE"
export APP_ENV=local APP_DEBUG=true APP_URL="http://localhost:$PORT" SANCTUM_STATEFUL_DOMAINS="localhost:$PORT"
export DB_CONNECTION=sqlite DB_DATABASE="$DATABASE" DB_URL=
export CACHE_STORE=file SESSION_DRIVER=database SESSION_COOKIE=vibekit_e2e QUEUE_CONNECTION=sync MAIL_MAILER=array
# AI requests go to e2e/gemini.php, never to the real service.
export GEMINI_API_KEY=e2e GEMINI_BASE_URL="http://127.0.0.1:$((PORT + 1))" DEMO_MODE=true PHP_CLI_SERVER_WORKERS=4
export BOOST_ENABLED=false

php -d variables_order=EGPCS artisan migrate --force --seed --quiet
cd public
exec php -d variables_order=EGPCS -S "localhost:$PORT" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php 2>"$STORAGE/logs/server.log"
