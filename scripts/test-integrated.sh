#!/usr/bin/env bash
set -Eeuo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/local-compose.sh"

unset APP_KEY APP_ENV
[[ -f $env_file && $(awk -F= '$1 == "APP_ENV" {print $2}' "$env_file") == local ]] || {
    printf 'Inicialize o ambiente local com bash scripts/bootstrap.sh.\n' >&2
    exit 1
}
[[ $# == 0 || ( $# == 1 && $1 == --http-only ) ]] || {
    printf 'Uso: bash scripts/test-integrated.sh [--http-only]\n' >&2
    exit 2
}
test_compose=("${compose[@]}" --profile test)
if [[ $# == 0 ]]; then
    build_cine_images --profile test build php-test e2e
    "${test_compose[@]}" up -d --wait --wait-timeout 90 db-test
    "${test_compose[@]}" run --rm --no-deps php-test php artisan migrate --seed --force --no-interaction
    "${test_compose[@]}" run --rm --no-deps php-test composer test
fi
printf '%s · SHA %s · Playwright contra http://web:8080\n' "$(date -u +%FT%TZ)" "$CINE_REVISION"
"${test_compose[@]}" run --rm --no-deps -e CINE_BASE_URL=http://web:8080 -e CINE_EXPECTED_REVISION="$CINE_REVISION" e2e
