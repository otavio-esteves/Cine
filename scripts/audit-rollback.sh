#!/usr/bin/env bash
# Uso interno, depois de isolar a origem no ensaio operacional.

previous_revision=92e03298b4bbb4f7e2ce6a09782c5fc1236a40a2
previous_app="$COMPOSE_PROJECT_NAME-app:previous-audit"
previous_web="$COMPOSE_PROJECT_NAME-web:previous-audit"
mkdir "$audit_dir/previous"
git archive "$previous_revision" | tar -xp -C "$audit_dir/previous"
docker build --quiet --target app --build-arg CINE_REVISION="$previous_revision" --tag "$previous_app" "$audit_dir/previous"
docker build --quiet --target web --build-arg CINE_REVISION="$previous_revision" --tag "$previous_web" "$audit_dir/previous"

printf 'services:\n  app:\n    image: "%s"\n  web:\n    image: "%s"\n' "$previous_app" "$previous_web" > "$audit_dir/rollback.yaml"
rollback_compose=("${operations_compose[@]}" -f "$audit_dir/rollback.yaml")
release_smoke=(run --rm --no-deps -v "$CINE_OPERATIONS_TLS_DIR/cert.pem:/app/audit/cert.pem:ro"
    -e NODE_EXTRA_CA_CERTS=/app/audit/cert.pem -e CINE_OPERATIONS_URL=https://edge:8443)
rollback_start=$SECONDS
"${rollback_compose[@]}" up -d --no-build --wait --wait-timeout 90 app web
"${rollback_compose[@]}" "${release_smoke[@]}" -e CINE_EXPECT_RELEASE="$previous_revision" -e CINE_ROLLBACK=1     e2e node --test tests/integration/release.test.mjs
printf 'Reversão para a fundação compatível: %s s.\n' "$((SECONDS - rollback_start))"
"${operations_compose[@]}" up -d --no-build --wait --wait-timeout 90 app web
"${operations_compose[@]}" "${release_smoke[@]}" -e CINE_EXPECT_RELEASE="$CINE_REVISION"     e2e node --test tests/integration/release.test.mjs
docker image rm "$previous_app" "$previous_web" >/dev/null
