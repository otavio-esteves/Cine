#!/usr/bin/env bash
set -Eeuo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/local-compose.sh"

umask 077
mkdir -p "$root/.local"
audit_dir=$(mktemp -d "$root/.local/audit.XXXXXX")
export CINE_ENV_FILE="$audit_dir/.env"
export COMPOSE_PROJECT_NAME="cine-audit-${audit_dir##*.}"
COMPOSE_PROJECT_NAME=${COMPOSE_PROJECT_NAME,,}
export CINE_PORT=0
export CINE_FRONT_INTERNAL=true
source "$root/scripts/local-compose.sh"
cp .env.example "$env_file"
export CINE_AUDIT_PASSWORD
CINE_AUDIT_PASSWORD=$(openssl rand -hex 32)
{
    printf 'CINE_VOD_KEY=%s\n' "$(openssl rand -hex 32)"
    printf 'CINE_VOD_EVENT_KEY=%s\n' "$(openssl rand -hex 32)"
    printf 'CINE_AUDIT_PASSWORD=%s\n' "$CINE_AUDIT_PASSWORD"
} >> "$env_file"
audit_compose=("${compose[@]}" -f "$root/compose.audit.yaml" --profile test)
cleanup() {
    if declare -p operations_compose >/dev/null 2>&1; then
        "${operations_compose[@]}" down --volumes --remove-orphans --rmi local
    else
        "${audit_compose[@]}" down --volumes --remove-orphans --rmi local
    fi
    for previous_image in "${previous_app:-}" "${previous_web:-}"; do
        if [[ -n $previous_image ]] && docker image inspect "$previous_image" >/dev/null 2>&1; then
            docker image rm "$previous_image" >/dev/null
        fi
    done
    find "$audit_dir" -depth -delete
}
trap cleanup EXIT
trap '"${audit_compose[@]}" logs --no-color --tail=25 web app vod >&2 || true' ERR

bash scripts/bootstrap.sh
bash scripts/test-integrated.sh
bash scripts/check-package.sh
"${audit_compose[@]}" run --rm --no-deps -v "$root/tests/fixtures:/app/cine-fixtures:ro" \
    app php artisan db:seed --class=AuditCatalogSeeder --force
"${audit_compose[@]}" build vod
"${audit_compose[@]}" up -d --wait --wait-timeout 90 app web worker scheduler vod
"${audit_compose[@]}" exec -T worker php artisan cine:queue-health
"${audit_compose[@]}" stop redis
"${audit_compose[@]}" exec -T vod python3 - <<'PY'
import os
from urllib.error import HTTPError
from urllib.request import Request, urlopen

with urlopen(Request("http://web:8080/__cine/vod/allowed/10000000-0000-4000-8000-000000000004",
                     headers={"Authorization": "Bearer " + os.environ["CINE_VOD_KEY"]}), timeout=10) as response:
    assert response.status == 204 and "Set-Cookie" not in response.headers
try:
    urlopen("http://web:8080/", timeout=10)
except HTTPError as error:
    assert error.code == 503 and error.headers["Retry-After"] == "2"
else:
    raise AssertionError("A aplicação deveria sinalizar indisponibilidade do Redis.")
print("Redis indisponível: página HTTP 503 e autorização privada HTTP 204.")
PY
"${audit_compose[@]}" up -d --wait --wait-timeout 30 redis
"${audit_compose[@]}" run --rm --no-deps -e CINE_CATALOG_AUDIT_URL=http://web:8080 e2e node --test tests/integration/catalog.test.mjs
"${audit_compose[@]}" exec -T vod python3 - < "$root/tests/vod_restart.py"
"${audit_compose[@]}" exec -T vod python3 - < "$root/tests/vod_sync.py"
film_version=10000000-0000-4000-8000-000000000004
episode_version=10000000-0000-4000-8000-000000000007
"${audit_compose[@]}" exec -T vod python3 service.py fixture "$film_version"
"${audit_compose[@]}" exec -T vod python3 service.py fixture-mkv "$episode_version"
"${audit_compose[@]}" exec -T vod cat "/tmp/cine-vod/$film_version/source.mp4" > "$audit_dir/input.mp4"
"${audit_compose[@]}" exec -T vod cat "/tmp/cine-vod/$episode_version/source.mkv" > "$audit_dir/episode.mkv"
chmod 644 "$audit_dir/input.mp4" "$audit_dir/episode.mkv"
"${audit_compose[@]}" run --rm --no-deps app php artisan db:seed --class=AuditIdentitySeeder --force
mkdir -m 700 "$audit_dir/gpg"
openssl rand -hex 32 > "$audit_dir/backup.key"
gpg_audit=(gpg --homedir "$audit_dir/gpg" --batch --yes --pinentry-mode loopback --passphrase-file "$audit_dir/backup.key")
backup_time=$SECONDS
"${audit_compose[@]}" exec -T db sh -ec 'pg_dump -Fc -U "$POSTGRES_USER" -d "$POSTGRES_DB"' |
    "${gpg_audit[@]}" --symmetric --cipher-algo AES256 --output "$audit_dir/catalog.gpg"
original_hash=$(sha256sum "$audit_dir/input.mp4" | cut -d' ' -f1)
episode_hash=$(sha256sum "$audit_dir/episode.mkv" | cut -d' ' -f1)
"${gpg_audit[@]}" --symmetric --cipher-algo AES256 --output "$audit_dir/original.gpg" "$audit_dir/input.mp4"
"${gpg_audit[@]}" --symmetric --cipher-algo AES256 --output "$audit_dir/episode.gpg" "$audit_dir/episode.mkv"
"${audit_compose[@]}" run --rm --no-deps -v "$audit_dir/input.mp4:/app/audit/input.mp4:ro" \
    -v "$audit_dir/episode.mkv:/app/audit/episode.mkv:ro" \
    -e CINE_CATALOG_AUDIT_URL=http://web:8080 -e CINE_AUDIT_PASSWORD e2e node --test tests/integration/vod.test.mjs
source "$root/scripts/audit-operations.sh"
