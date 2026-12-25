#!/usr/bin/env bash
set -Eeuo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/local-compose.sh"

for service in app web; do
    container_id=$("${compose[@]}" ps -q "$service")
    [[ -n $container_id ]]
    image_id=$(docker container inspect "$container_id" --format '{{.Image}}')
    if [[ $service == app ]]; then
        for process in worker scheduler; do
            process_id=$("${compose[@]}" ps -q "$process")
            [[ -n $process_id && $(docker container inspect "$process_id" --format '{{.Image}}') == "$image_id" ]] || {
                printf 'O serviço %s precisa estar ativo e usar a mesma imagem de app.\n' "$process" >&2
                exit 1
            }
        done
    fi
    printf '%s · %s\n' "$service" "$image_id"
    [[ $(docker container inspect "$container_id" --format '{{index .Config.Labels "org.opencontainers.image.revision"}}') == "$CINE_REVISION" ]]
    [[ $(docker container inspect "$container_id" --format '{{.HostConfig.ReadonlyRootfs}}') == true ]]

    "${compose[@]}" exec -T "$service" sh -ec '
        test "$(id -u)" != 0
        if command -v composer >/dev/null || command -v node >/dev/null; then
            printf "Ferramenta de build no pacote de execução.\n" >&2
            exit 1
        fi
        for path in .env .git assets docs references tests node_modules index.html; do
            test ! -e "/app/$path" || { printf "Arquivo indevido: %s\n" "$path" >&2; exit 1; }
        done
        unexpected_media=$(find /app -path /app/vite-local -prune -o \
            \( -iname "*.mp4" -o -iname "*.mkv" -o -iname "*.vtt" -o -iname "*.webp" -o -name "catalog.js" \) \
            ! -path "/app/public/build/assets/cinne-intro-*.webp" -print)
        test -z "$unexpected_media" || { printf "Arquivo de mídia indevido no pacote.\n" >&2; exit 1; }
        cd /app/public
        find . -type f | sort
        test -z "$(find . -type l -print)"
    ' | awk '
        /^\.\/index\.php$/ || /^\.\/build\/manifest\.json$/ || /^\.\/build\/assets\/[[:alnum:]_-]+-[[:alnum:]_-]+\.(css|js)$/ || /^\.\/build\/assets\/(inter|barlow-condensed-800|bricolage-grotesque-cinne)-[[:alnum:]_-]+\.woff2$/ || /^\.\/build\/assets\/profile-avatars-[[:alnum:]_-]+\.jpg$/ { print; next }
        /^\.\/build\/assets\/hls\.worker-[[:alnum:]_-]+\.js$/ { print; next }
        /^\.\/build\/assets\/profile-avatar-(axolote|astronauta|jardineira|samambaia|gatuno|montanhista|partitura)-[[:alnum:]_-]+\.jpg$/ { print; next }
        /^\.\/build\/assets\/cinne-intro-[[:alnum:]_-]+\.webp$/ || /^\.\/build\/assets\/cinne-icon-[[:alnum:]_-]+\.svg$/ { print; next }
        { print "Arquivo público fora da lista: " $0 > "/dev/stderr"; invalid=1 }
        END { exit invalid || NR == 0 }
    '
done

for service in app web; do
    "${compose[@]}" exec -T "$service" sh -c 'cd /app/public && sha256sum build/assets/* build/manifest.json'
done | sort | uniq -c | awk '
    $1 != 2 { invalid=1 }
    { print }
    END { exit invalid || NR < 2 }
'
