#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
KID_TOKEN="${KID_TOKEN:-}"
PARENT_TOKEN="${PARENT_TOKEN:-}"
CHILD_ID="${CHILD_ID:-1}"

REQUIRED_KEYS_PATTERN='app.award_redemption.not_found|app.extension.unauthenticated|app.extension.forbidden|app.extension.unable_to_load_goals|app.extension.invalid_state|app.extension.connection_expired|app.extension.connection_consumed|app.extension.connection_invalid|app.extension.goal_created|app.extension.server_error|app.extension.goal_not_pending|app.extension.goal_approved'
HARDCODED_PATTERN='Invalid state|Connection request expired|Unable to load goals|Goal created\.|Goal is not pending\.|Goal approved\.|Server Error|Forbidden|Unauthenticated'

require_cmd() {
    if ! command -v "$1" >/dev/null 2>&1; then
        echo "Missing required command: $1" >&2
        exit 1
    fi
}

maybe_require_cmd() {
    command -v "$1" >/dev/null 2>&1
}

section() {
    printf '\n[%s]\n' "$1"
}

print_response() {
    local body="$1"

    if command -v jq >/dev/null 2>&1; then
        printf '%s\n' "$body" | jq .
    else
        printf '%s\n' "$body"
    fi
}

http_json() {
    local method="$1"
    local url="$2"
    local token="${3:-}"
    local payload="${4:-}"

    local tmp_body
    tmp_body="$(mktemp)"

    local args=(
        -sS
        -o "$tmp_body"
        -w '%{http_code}'
        -X "$method"
        -H 'Accept: application/json'
    )

    if [[ -n "$token" ]]; then
        args+=(-H "Authorization: Bearer $token")
    fi

    if [[ -n "$payload" ]]; then
        args+=(-H 'Content-Type: application/json' -d "$payload")
    fi

    local status
    status="$(curl "${args[@]}" "$url")"

    echo "HTTP $status"
    print_response "$(cat "$tmp_body")"
    rm -f "$tmp_body"
}

section "Local checks"
require_cmd rg
require_cmd curl

cd "$ROOT_DIR"

section "Localization keys"
rg -n "$REQUIRED_KEYS_PATTERN" \
    resources/lang/en/app.php \
    resources/lang/lt/app.php \
    resources/lang/de/app.php \
    lang/en.json \
    lang/lt.json

if maybe_require_cmd php && [[ -f vendor/autoload.php ]]; then
    section "Active translation probe"
    translation_output="$(
        php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $kernel = $app->make("Illuminate\\Contracts\\Console\\Kernel"); $kernel->bootstrap(); echo __("app.extension.invalid_state"), PHP_EOL; echo __("app.award_redemption.not_found"), PHP_EOL;'
    )"
    printf '%s\n' "$translation_output"

    if printf '%s\n' "$translation_output" | rg -n '^app\.' >/dev/null 2>&1; then
        echo "Laravel returned untranslated localization keys. Review resources/lang configuration." >&2
        exit 1
    fi
fi

section "Hardcoded message regression check"
if rg -n "$HARDCODED_PATTERN" app/Http/Controllers/Api/V1/ExtensionController.php; then
    echo "Found hardcoded extension messages. Review required." >&2
    exit 1
else
    echo "No hardcoded extension messages found."
fi

section "Non-auth guard"
http_json "GET" "$BASE_URL/api/v1/extension/goals"

section "Connect invalid state"
http_json "GET" "$BASE_URL/api/v1/extension/connect/poll?state=bad_state"

if [[ -z "$KID_TOKEN" || -z "$PARENT_TOKEN" ]]; then
    section "Authenticated smoke skipped"
    echo "Set KID_TOKEN and PARENT_TOKEN to run authenticated extension checks."
    exit 0
fi

section "Family summary"
http_json "GET" "$BASE_URL/api/v1/extension/family" "$KID_TOKEN"

section "Metrics"
http_json "GET" "$BASE_URL/api/v1/extension/metrics" "$PARENT_TOKEN"

section "Goals list"
http_json "GET" "$BASE_URL/api/v1/extension/goals" "$KID_TOKEN"

section "Create goal"
http_json \
    "POST" \
    "$BASE_URL/api/v1/extension/goals" \
    "$PARENT_TOKEN" \
    "{\"title\":\"Smoke\",\"target_lemo\":10,\"child_id\":$CHILD_ID}"
