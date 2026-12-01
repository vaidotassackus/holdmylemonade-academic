#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BREW_BIN="${BREW_BIN:-}"
DB_NAME="${DB_NAME:-holdmylemonade_local}"
DB_USER="${DB_USER:-holdmylemonade}"
DB_PASSWORD="${DB_PASSWORD:-holdmylemonade_local}"
APP_URL_VALUE="${APP_URL_VALUE:-http://127.0.0.1:8000}"
MYSQL_ROOT_ARGS="${MYSQL_ROOT_ARGS:---protocol=socket --socket=/tmp/mysql.sock -u root}"

if [[ -z "$BREW_BIN" ]]; then
    if [[ -x /opt/homebrew/bin/brew ]]; then
        BREW_BIN="/opt/homebrew/bin/brew"
    elif [[ -x /usr/local/bin/brew ]]; then
        BREW_BIN="/usr/local/bin/brew"
    else
        echo "Homebrew not found. Install Homebrew first." >&2
        exit 1
    fi
fi

eval "$("$BREW_BIN" shellenv)"

require_cmd() {
    if ! command -v "$1" >/dev/null 2>&1; then
        echo "Missing required command after install: $1" >&2
        exit 1
    fi
}

upsert_env() {
    local key="$1"
    local value="$2"
    local env_file="$3"

    if rg -q "^${key}=" "$env_file"; then
        sed -i '' "s#^${key}=.*#${key}=${value}#" "$env_file"
    else
        printf '%s=%s\n' "$key" "$value" >> "$env_file"
    fi
}

echo "[1/6] Installing local dependencies"
brew install php composer mysql node ripgrep

require_cmd php
require_cmd composer
require_cmd mysql
require_cmd npm
require_cmd rg

echo "[2/6] Starting MySQL"
brew services start mysql

echo "[3/6] Creating local database and app user"
mysql $MYSQL_ROOT_ARGS <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

cd "$ROOT_DIR"

echo "[4/6] Preparing .env"
if [[ ! -f .env ]]; then
    cp .env.example .env
fi

upsert_env "APP_NAME" "\"Hold My Lemonade\"" ".env"
upsert_env "APP_URL" "$APP_URL_VALUE" ".env"
upsert_env "DB_CONNECTION" "mysql" ".env"
upsert_env "DB_HOST" "127.0.0.1" ".env"
upsert_env "DB_PORT" "3306" ".env"
upsert_env "DB_DATABASE" "$DB_NAME" ".env"
upsert_env "DB_USERNAME" "$DB_USER" ".env"
upsert_env "DB_PASSWORD" "$DB_PASSWORD" ".env"

echo "[5/6] Installing project dependencies and running migrations"
composer setup

echo "[6/6] Done"
echo "Run these in separate terminals:"
echo "  source ~/.zshrc"
echo "  php artisan serve"
echo "  ./scripts/qa-smoke-extension-localization.sh"
