#!/usr/bin/env bash
# Uso interno da auditoria local, depois que a obra de teste foi revogada.

restore_start=$SECONDS
gpg_audit=(gpg --homedir "$audit_dir/gpg" --batch --yes --pinentry-mode loopback --passphrase-file "$audit_dir/backup.key")
"${audit_compose[@]}" exec -T app php artisan cine:access-decisions |
    "${gpg_audit[@]}" --symmetric --cipher-algo AES256 --output "$audit_dir/decisions.gpg"
"${gpg_audit[@]}" --output "$audit_dir/catalog.dump" --decrypt "$audit_dir/catalog.gpg"
"${gpg_audit[@]}" --output "$audit_dir/decisions.jsonl" --decrypt "$audit_dir/decisions.gpg"
restored_hash=$("${gpg_audit[@]}" --decrypt "$audit_dir/original.gpg" | sha256sum | cut -d' ' -f1)
[[ $restored_hash == "$original_hash" ]]
printf 'SHA-256 do original sintético restaurado conferido.\n'
"${audit_compose[@]}" exec -T db sh -ec 'createdb -U "$POSTGRES_USER" cine_restore'
"${audit_compose[@]}" exec -T db sh -ec 'pg_restore --exit-on-error --no-owner -U "$POSTGRES_USER" -d cine_restore' < "$audit_dir/catalog.dump"
before=$("${audit_compose[@]}" exec -T db sh -ec '
    psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d cine_restore -Atc "$1"
' sh "SELECT withdrawn_at IS NULL FROM titles WHERE id = '10000000-0000-4000-8000-000000000001';")
[[ $before == t ]]
chmod 644 "$audit_dir/decisions.jsonl"
for replay in 1 2; do
    "${audit_compose[@]}" run --rm -T --no-deps -e DB_DATABASE=cine_restore -e CINE_RESTORE_MODE=true \
        -v "$audit_dir/decisions.jsonl:/app/audit/decisions.jsonl:ro" app php artisan cine:restore-decisions /app/audit/decisions.jsonl
done
"${audit_compose[@]}" run --rm --no-deps -e DB_DATABASE=cine_restore -e CINE_RESTORE_MODE=true app php artisan cine:audit-restored
"${audit_compose[@]}" up -d --no-deps --force-recreate vod
"${gpg_audit[@]}" --decrypt "$audit_dir/original.gpg" |
    "${audit_compose[@]}" exec -T vod python3 service.py restore-original "$film_version" "$original_hash"
"${gpg_audit[@]}" --decrypt "$audit_dir/episode.gpg" |
    "${audit_compose[@]}" exec -T vod python3 service.py restore-original "$episode_version" "$episode_hash"
DB_DATABASE=cine_restore "${audit_compose[@]}" up -d --no-deps --wait --wait-timeout 90 app
playback_status=0
"${audit_compose[@]}" run --rm --no-deps -e CINE_CATALOG_AUDIT_URL=http://web:8080 \
    e2e node --test tests/integration/restored.test.mjs || playback_status=$?
if ((playback_status == 0)); then
    printf 'Restauração sintética validada em %s s. Intervalo entre cópia e recuperação solicitada de %s s.\n' \
        "$((SECONDS - restore_start))" "$((restore_start - backup_time))"
else
    printf 'A verificação de mídia restaurada falhou com código %s. Os testes de TLS e reversão continuam.\n' "$playback_status" >&2
fi
"${audit_compose[@]}" up -d --no-deps --wait --wait-timeout 90 app

export CINE_OPERATIONS_TLS_DIR="$audit_dir/tls"
mkdir -m 755 "$CINE_OPERATIONS_TLS_DIR"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=edge' -addext 'subjectAltName=DNS:edge' \
    -keyout "$CINE_OPERATIONS_TLS_DIR/key.pem" -out "$CINE_OPERATIONS_TLS_DIR/cert.pem" 2>/dev/null
chmod 644 "$CINE_OPERATIONS_TLS_DIR"/{key.pem,cert.pem}
operations_compose=("${audit_compose[@]}" -f "$root/compose.operations-audit.yaml" --profile operations)
"${operations_compose[@]}" up -d --wait edge
edge_id=$("${operations_compose[@]}" ps -q edge)
export CINE_OPERATIONS_PROXY_IP
CINE_OPERATIONS_PROXY_IP=$(docker inspect --format "{{(index .NetworkSettings.Networks \"${COMPOSE_PROJECT_NAME}_front\").IPAddress}}" "$edge_id")
[[ -n $CINE_OPERATIONS_PROXY_IP ]]
"${operations_compose[@]}" up -d --wait --wait-timeout 90 app web
web_id=$("${operations_compose[@]}" ps -q web)
[[ $(docker inspect --format '{{len .HostConfig.PortBindings}}' "$web_id") == 0 ]]
performance_status=0
"${operations_compose[@]}" run --rm --no-deps -v "$CINE_OPERATIONS_TLS_DIR/cert.pem:/app/audit/cert.pem:ro" \
    -e NODE_EXTRA_CA_CERTS=/app/audit/cert.pem -e CINE_OPERATIONS_URL=https://edge:8443 \
    e2e node --test tests/integration/operations.test.mjs || performance_status=$?
logs=$("${operations_compose[@]}" logs --no-color --no-log-prefix web)
[[ $logs == *'"route":"search"'* && $logs != *'cine-audit-sensitive-query'* ]]
printf 'O log registrou a rota de busca e omitiu a consulta.\n'
source "$root/scripts/audit-rollback.sh"
"${operations_compose[@]}" stop edge
"${operations_compose[@]}" rm -f edge
if ((playback_status != 0)); then
    return "$playback_status"
fi
return "$performance_status"
