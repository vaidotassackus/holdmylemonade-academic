#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BREW_BIN="${BREW_BIN:-}"
PARENT_LOGIN="${PARENT_LOGIN:-}"
KID_LOGIN="${KID_LOGIN:-}"
PARENT_TOKEN_NAME="${PARENT_TOKEN_NAME:-smoke-parent}"
KID_TOKEN_NAME="${KID_TOKEN_NAME:-smoke-kid}"
SEED_DEMO="${SEED_DEMO:-0}"
OUTPUT_MODE="${OUTPUT_MODE:-pretty}"

cd "$ROOT_DIR"

if ! command -v php >/dev/null 2>&1; then
    if [[ -z "$BREW_BIN" ]]; then
        if [[ -x /opt/homebrew/bin/brew ]]; then
            BREW_BIN="/opt/homebrew/bin/brew"
        elif [[ -x /usr/local/bin/brew ]]; then
            BREW_BIN="/usr/local/bin/brew"
        fi
    fi

    if [[ -n "$BREW_BIN" ]]; then
        eval "$("$BREW_BIN" shellenv)"
    fi
fi

if ! command -v php >/dev/null 2>&1; then
    echo "Missing required command: php" >&2
    exit 1
fi

if [[ ! -f vendor/autoload.php ]]; then
    echo "Run composer install/setup first. vendor/autoload.php is missing." >&2
    exit 1
fi

if [[ "$SEED_DEMO" == "1" ]]; then
    php artisan db:seed --class=DemoFamilySeeder --no-interaction >/dev/null
fi

export PARENT_LOGIN KID_LOGIN PARENT_TOKEN_NAME KID_TOKEN_NAME OUTPUT_MODE

php <<'PHP'
<?php

require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$kernel = $app->make('Illuminate\Contracts\Console\Kernel');
$kernel->bootstrap();

$findUser = function (?string $login, string $role) {
    $query = \App\Models\User::query()->where('role', $role);

    if ($login !== null && $login !== '') {
        $query->where(function ($inner) use ($login) {
            $inner->where('email', $login)->orWhere('username', $login);
        });
    }

    $user = $query->orderBy('id')->first();

    if (! $user) {
        $hint = $login ? " for login {$login}" : '';
        fwrite(STDERR, "No {$role} user found{$hint}.\n");
        exit(1);
    }

    return $user;
};

$parentLogin = getenv('PARENT_LOGIN') ?: null;
$kidLogin = getenv('KID_LOGIN') ?: null;

if ($parentLogin || $kidLogin) {
    $parent = $parentLogin ? $findUser($parentLogin, 'parent') : null;
    $kid = $kidLogin ? $findUser($kidLogin, 'kid') : null;

    if (! $parent && $kid) {
        $parent = \App\Models\User::query()
            ->where('role', 'parent')
            ->where('family_id', $kid->family_id)
            ->orderBy('id')
            ->first();
    }

    if (! $kid && $parent) {
        $kid = \App\Models\User::query()
            ->where('role', 'kid')
            ->where('family_id', $parent->family_id)
            ->orderBy('id')
            ->first();
    }
} else {
    $parent = \App\Models\User::query()
        ->where('role', 'parent')
        ->whereNotNull('family_id')
        ->whereExists(function ($query) {
            $query->selectRaw('1')
                ->from('users as kids')
                ->whereColumn('kids.family_id', 'users.family_id')
                ->where('kids.role', 'kid');
        })
        ->orderBy('id')
        ->first();

    $kid = $parent
        ? \App\Models\User::query()
            ->where('role', 'kid')
            ->where('family_id', $parent->family_id)
            ->orderBy('id')
            ->first()
        : null;
}

if (! $parent) {
    fwrite(STDERR, "No parent user found for smoke token generation.\n");
    exit(1);
}

if (! $kid) {
    fwrite(STDERR, "No kid user found for smoke token generation.\n");
    exit(1);
}

if ((int) $parent->family_id !== (int) $kid->family_id) {
    fwrite(STDERR, "Parent and kid users are not in the same family.\n");
    exit(1);
}

$parentTokenName = getenv('PARENT_TOKEN_NAME') ?: 'smoke-parent';
$kidTokenName = getenv('KID_TOKEN_NAME') ?: 'smoke-kid';
$outputMode = getenv('OUTPUT_MODE') ?: 'pretty';

$parent->tokens()->where('name', $parentTokenName)->delete();
$kid->tokens()->where('name', $kidTokenName)->delete();

$parentToken = $parent->createToken($parentTokenName)->plainTextToken;
$kidToken = $kid->createToken($kidTokenName)->plainTextToken;
$parentLoginUsed = $parent->email ?: ($parent->username ?: (string) $parent->id);
$kidLoginUsed = $kid->email ?: ($kid->username ?: (string) $kid->id);

$exports = [
    "export PARENT_TOKEN='{$parentToken}'",
    "export KID_TOKEN='{$kidToken}'",
    "export CHILD_ID='{$kid->id}'",
    "export PARENT_LOGIN_USED='{$parentLoginUsed}'",
    "export KID_LOGIN_USED='{$kidLoginUsed}'",
];

if ($outputMode === 'exports') {
    echo implode(PHP_EOL, $exports) . PHP_EOL;
    exit(0);
}

echo "Parent: {$parent->name} <" . ($parent->email ?? $parent->username ?? 'n/a') . "> id={$parent->id}" . PHP_EOL;
echo "Kid: {$kid->name} <" . ($kid->email ?? $kid->username ?? 'n/a') . "> id={$kid->id}" . PHP_EOL;
echo PHP_EOL;
echo implode(PHP_EOL, $exports) . PHP_EOL;
PHP
