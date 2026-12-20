#!/usr/bin/env bash
# Uso interno, depois de isolar a origem no ensaio operacional.

previous_ref=${CINE_ROLLBACK_REVISION:-HEAD^1}
if [[ $CINE_REVISION == local-unverified && -z ${CINE_ROLLBACK_REVISION:-} ]]; then
    previous_ref=HEAD
fi
previous_revision=$(git rev-parse --verify "${previous_ref}^{commit}")
[[ $previous_revision != "$CINE_REVISION" ]]
previous_app="$COMPOSE_PROJECT_NAME-app:previous-audit"
previous_web="$COMPOSE_PROJECT_NAME-web:previous-audit"
mkdir "$audit_dir/previous"
git archive "$previous_revision" | tar -xp -C "$audit_dir/previous"
docker build --quiet --target app --build-arg CINE_REVISION="$previous_revision" --tag "$previous_app" "$audit_dir/previous"
docker build --quiet --target web --build-arg CINE_REVISION="$previous_revision" --tag "$previous_web" "$audit_dir/previous"

printf 'services:\n  app:\n    image: "%s"\n  worker:\n    image: "%s"\n  scheduler:\n    image: "%s"\n  web:\n    image: "%s"\n' \
    "$previous_app" "$previous_app" "$previous_app" "$previous_web" > "$audit_dir/rollback.yaml"
rollback_compose=("${operations_compose[@]}" -f "$audit_dir/rollback.yaml")
release_smoke=(run --rm --no-deps -v "$CINE_OPERATIONS_TLS_DIR/cert.pem:/app/audit/cert.pem:ro"
    -e NODE_EXTRA_CA_CERTS=/app/audit/cert.pem -e CINE_OPERATIONS_URL=https://edge:8443)
verify_release() {
    local revision=$1 app_image=$2 web_image=$3 service expected_id container_id
    shift 3
    for service in app worker scheduler web; do
        if [[ $service == web ]]; then
            expected_id=$(docker image inspect --format '{{.Id}}' "$web_image")
        else
            expected_id=$(docker image inspect --format '{{.Id}}' "$app_image")
        fi
        container_id=$("$@" ps -q "$service")
        [[ -n $container_id && $(docker inspect --format '{{.Image}}' "$container_id") == "$expected_id" ]]
        [[ $(docker inspect --format '{{index .Config.Labels "org.opencontainers.image.revision"}}' "$container_id") == "$revision" ]]
    done
    "$@" "${release_smoke[@]}" -e CINE_EXPECT_RELEASE="$revision" e2e node --test tests/integration/release.test.mjs
}

rollback_start=$SECONDS
"${operations_compose[@]}" stop worker scheduler
"${rollback_compose[@]}" up -d --no-build --wait --wait-timeout 90 app web worker scheduler
verify_release "$previous_revision" "$previous_app" "$previous_web" "${rollback_compose[@]}"
printf 'Reversão para %s: %s s.\n' "${previous_revision:0:12}" "$((SECONDS - rollback_start))"
"${rollback_compose[@]}" stop worker scheduler
"${operations_compose[@]}" up -d --no-build --wait --wait-timeout 90 app web worker scheduler
verify_release "$CINE_REVISION" "$COMPOSE_PROJECT_NAME-app:local" "$COMPOSE_PROJECT_NAME-web:local" "${operations_compose[@]}"
docker image rm "$previous_app" "$previous_web" >/dev/null
