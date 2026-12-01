# Local MySQL setup on a new Mac

This project can run locally with MySQL. The local development database used here is:

- database: `holdmylemonade_local`
- user: `holdmylemonade`
- password: `holdmylemonade_local`

## One-command setup

For a fresh Mac where Homebrew already exists, you can bootstrap everything with:

```bash
./scripts/bootstrap-local-mac-mysql.sh
```

Optional overrides:

```bash
DB_NAME="holdmylemonade_local" \
DB_USER="holdmylemonade" \
DB_PASSWORD="holdmylemonade_local" \
APP_URL_VALUE="http://127.0.0.1:8000" \
./scripts/bootstrap-local-mac-mysql.sh
```

If MySQL root requires different auth flags, override `MYSQL_ROOT_ARGS`, for example:

```bash
MYSQL_ROOT_ARGS="--protocol=socket --socket=/tmp/mysql.sock -u root -p" \
./scripts/bootstrap-local-mac-mysql.sh
```

## 1. Install required tools

If Homebrew is not in your shell path, add it:

```bash
echo 'eval "$(/opt/homebrew/bin/brew shellenv)"' > ~/.zshrc
```

Install the required packages:

```bash
eval "$(/opt/homebrew/bin/brew shellenv)"
brew install php composer mysql node ripgrep
```

## 2. Start MySQL

```bash
eval "$(/opt/homebrew/bin/brew shellenv)"
brew services start mysql
```

## 3. Create the local database and app user

```bash
eval "$(/opt/homebrew/bin/brew shellenv)"
mysql --protocol=socket --socket=/tmp/mysql.sock -u root -e "
CREATE DATABASE IF NOT EXISTS holdmylemonade_local CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'holdmylemonade'@'localhost' IDENTIFIED BY 'holdmylemonade_local';
GRANT ALL PRIVILEGES ON holdmylemonade_local.* TO 'holdmylemonade'@'localhost';
FLUSH PRIVILEGES;
"
```

## 4. Create `.env`

If `.env` does not exist:

```bash
cp .env.example .env
```

Use these DB settings:

```dotenv
APP_NAME="Hold My Lemonade"
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=holdmylemonade_local
DB_USERNAME=holdmylemonade
DB_PASSWORD=holdmylemonade_local
```

## 5. Install project dependencies and run migrations

```bash
eval "$(/opt/homebrew/bin/brew shellenv)"
composer setup
```

This performs:

- `composer install`
- app key generation
- database migrations
- `npm install`
- production asset build

## 6. Run the app locally

Backend:

```bash
eval "$(/opt/homebrew/bin/brew shellenv)"
php artisan serve
```

Optional frontend dev server:

```bash
eval "$(/opt/homebrew/bin/brew shellenv)"
npm run dev
```

Or run the combined development workflow:

```bash
eval "$(/opt/homebrew/bin/brew shellenv)"
composer dev
```

## 7. Smoke test locally

After the app is reachable at `http://127.0.0.1:8000`:

```bash
./scripts/qa-smoke-extension-localization.sh
```

For authenticated smoke checks:

```bash
BASE_URL="http://127.0.0.1:8000" \
KID_TOKEN="..." \
PARENT_TOKEN="..." \
CHILD_ID="1" \
./scripts/qa-smoke-extension-localization.sh
```
