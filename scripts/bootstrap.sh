#!/usr/bin/env bash
set -Eeuo pipefail

for dependency in git docker flock awk df tar; do
    command -v "$dependency" >/dev/null || { printf 'Dependência ausente: %s\n' "$dependency" >&2; exit 1; }
done
source "$(dirname "${BASH_SOURCE[0]}")/local-compose.sh"

docker info --format '{{.ServerVersion}}' >/dev/null
docker compose version --short >/dev/null
available_kb=$(df -Pk "$root" | awk 'NR == 2 {print $4}')
if (( available_kb < 2097152 )); then
    printf 'O build precisa de pelo menos 2 GiB livres no diretório do projeto.\n' >&2
    exit 1
fi

umask 077
mkdir -p "$root/.local"
exec {lock_fd}>"$root/.local/bootstrap.lock"
flock -w 120 "$lock_fd"
trap 'printf "Falha na instalação. Inspecione docker compose ps e docker compose logs --tail=80. Os volumes foram preservados.\n" >&2' ERR
if [[ ! -f "$env_file" ]]; then
    cp .env.example "$env_file"
fi

# Impede que variáveis do shell substituam o ambiente local ou a chave do arquivo.
unset APP_KEY APP_ENV
[[ $(awk -F= '$1 == "APP_ENV" {print $2}' "$env_file") == local ]] || {
    printf 'Use um arquivo de ambiente local com APP_ENV=local.\n' >&2
    exit 1
}
"${compose[@]}" config --quiet
build_cine_images build app web
"${compose[@]}" up -d --wait --wait-timeout 120 db redis

if ! "${compose[@]}" run --rm --no-deps --entrypoint sh app -c 'test -n "$APP_KEY"'; then
    pristine=$("${compose[@]}" exec -T db sh -ec '
        psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "$1"
    ' sh "SELECT NOT EXISTS (SELECT 1 FROM pg_catalog.pg_class c
         JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname NOT IN ('pg_catalog', 'information_schema', 'pg_toast')
           AND n.nspname NOT LIKE 'pg_temp_%' AND n.nspname NOT LIKE 'pg_toast_temp_%'
           AND c.relkind IN ('r', 'p', 'm', 'S', 'v', 'f'));")
    if [[ $pristine != t ]]; then
        printf 'APP_KEY ausente em um banco já inicializado. Recupere a chave original.\n' >&2
        exit 1
    fi

    key=$("${compose[@]}" run --rm --no-deps -T app php artisan key:generate --show --no-ansi)
    [[ $key =~ ^base64:[A-Za-z0-9+/]{43}=$ ]]
    tmp_env=$(mktemp "${env_file}.XXXXXX")
    trap 'if [[ -n ${tmp_env:-} ]]; then rm -f "$tmp_env"; fi' EXIT
    printf 'APP_KEY=%s\n' "$key" > "$tmp_env"
    awk '!/^APP_KEY=/' "$env_file" >> "$tmp_env"
    mv "$tmp_env" "$env_file"
    tmp_env=
    unset key
fi

"${compose[@]}" run --rm --no-deps -T app php artisan migrate --seed --force --no-interaction
"${compose[@]}" up -d --wait --wait-timeout 150 app web worker scheduler

endpoint=$("${compose[@]}" exec -T web wget -qO- http://127.0.0.1:8080/__cine/verify)
[[ $endpoint == *'"application":"cine-laravel"'* && $endpoint == *"\"revision\":\"$CINE_REVISION\""* && $endpoint == *'"database_marker":"cine-m0"'* ]]
if [[ ${CINE_FRONT_INTERNAL:-false} == true ]]; then
    printf 'Cine disponível na rede isolada · revisão %s\n' "$CINE_REVISION"
else
    printf 'Cine em http://%s · revisão %s\n' "$("${compose[@]}" port web 8080)" "$CINE_REVISION"
fi
"${compose[@]}" ps
printf 'Diagnóstico com docker compose logs --tail=80.\n'
