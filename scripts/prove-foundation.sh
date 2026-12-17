#!/usr/bin/env bash
set -Eeuo pipefail
export CINE_REQUIRE_VERIFIED_BUILD=1
source "$(dirname "${BASH_SOURCE[0]}")/local-compose.sh"

# Somente os volumes do projeto efêmero criado por este script são removidos.
mkdir -p "$root/.local"
sandbox_dir=$(mktemp -d "$root/.local/proof.XXXXXX")
export CINE_ENV_FILE="$sandbox_dir/.env"
export COMPOSE_PROJECT_NAME="cine-proof-${sandbox_dir##*.}"
COMPOSE_PROJECT_NAME=${COMPOSE_PROJECT_NAME,,}
export CINE_PORT=0
source "$root/scripts/local-compose.sh"
cp .env.example "$env_file"
chmod 600 "$env_file"
cleanup() {
    "${compose[@]}" --profile test down --volumes --remove-orphans
    rm -f "$env_file" "$sandbox_dir/negative.tap"
    rmdir "$sandbox_dir"
}
trap cleanup EXIT

pg() {
    "${compose[@]}" exec -T db sh -ec 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "$1"' sh "$1"
}

snapshot() {
    awk '/^APP_KEY=/' "$env_file" | sha256sum
    pg "SELECT name || '=' || value FROM environment_checks ORDER BY name;"
    pg "SELECT migration || ':' || batch FROM migrations ORDER BY migration;"
    "${compose[@]}" exec -T app sha256sum composer.lock vendor/composer/installed.json
    "${compose[@]}" exec -T web sh -c 'sha256sum /app/public/build/assets/* /app/public/build/manifest.json'
}

printf '%s · Docker %s · Compose %s · SHA %s\n' "$(date -u +%FT%TZ)" "$(docker version --format '{{.Server.Version}}')" "$(docker compose version --short)" "$CINE_REVISION"
bash scripts/bootstrap.sh
pg "INSERT INTO environment_checks (name, value) VALUES ('bootstrap-sentinel', 'preserved');"
before=$(snapshot)
bash scripts/test-integrated.sh

bash scripts/bootstrap.sh
[[ $(snapshot) == "$before" ]]
[[ $(pg "SELECT count(*) FROM environment_checks WHERE name IN ('installation','bootstrap-sentinel');") == 2 ]]
printf 'Segunda instalação preservou chave, sentinela, migrações, dependências e assets.\n'
bash scripts/test-integrated.sh
bash scripts/check-package.sh

"${compose[@]}" stop app
if bash scripts/test-integrated.sh --http-only > "$sandbox_dir/negative.tap" 2>&1; then
    printf 'A suíte aceitou o Nginx sem PHP-FPM.\n' >&2
    exit 1
fi
cat "$sandbox_dir/negative.tap"
if ! grep -Eq 'Sonda dinâmica retornou HTTP (502|504)' "$sandbox_dir/negative.tap"; then
    printf 'A falha ocorreu fora da sonda dinâmica esperada.\n' >&2
    exit 1
fi
printf 'Controle negativo confirmado.\n'
"${compose[@]}" up -d --wait --wait-timeout 150 app
bash scripts/test-integrated.sh --http-only
