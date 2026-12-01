#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT="${PLAYWRIGHT_PORT:-8020}"
DB_FILE="${PLAYWRIGHT_SQLITE_DATABASE:-/tmp/holdmylemonade-playwright.sqlite}"

cd "$ROOT_DIR"

if [[ ! -f .env ]]; then
    cp .env.example .env
fi

if ! command -v php >/dev/null 2>&1; then
    if [[ -x /opt/homebrew/bin/brew ]]; then
        eval "$(/opt/homebrew/bin/brew shellenv)"
    elif [[ -x /usr/local/bin/brew ]]; then
        eval "$(/usr/local/bin/brew shellenv)"
    fi
fi

if ! command -v php >/dev/null 2>&1; then
    echo "Missing required command: php" >&2
    exit 1
fi

if ! command -v npm >/dev/null 2>&1; then
    echo "Missing required command: npm" >&2
    exit 1
fi

if [[ ! -f vendor/autoload.php ]]; then
    echo "Run composer install/setup first. vendor/autoload.php is missing." >&2
    exit 1
fi

if ! grep -Eq '^APP_KEY=base64:' .env; then
    php artisan key:generate --force --no-interaction >/dev/null
fi

rm -f "$DB_FILE"
touch "$DB_FILE"

export APP_ENV=testing
export DB_CONNECTION=sqlite
export DB_DATABASE="$DB_FILE"
export CACHE_STORE=array
export QUEUE_CONNECTION=sync
export SESSION_DRIVER=file

npm run build >/dev/null
php artisan migrate:fresh --seed --seeder=DemoFamilySeeder --force --no-interaction >/dev/null
php artisan db:seed --class=ArticleSeeder --force --no-interaction >/dev/null
php artisan articles:sync --no-interaction >/dev/null

exec php artisan serve --host=127.0.0.1 --port="$PORT" --no-reload
