#!/usr/bin/env bash
# Uso interno dos scripts locais.
root=$(git -C "$(dirname "${BASH_SOURCE[0]}")" rev-parse --show-toplevel)
cd "$root"
env_file=${CINE_ENV_FILE:-$root/.env}
compose=(docker compose --env-file "$env_file" -f "$root/compose.yaml" -f "$root/compose.override.yaml")
export CINE_REVISION
CINE_REVISION=$(git rev-parse HEAD)
