#!/usr/bin/env bash
# Uso interno dos scripts locais.
root=$(git -C "$(dirname "${BASH_SOURCE[0]}")" rev-parse --show-toplevel)
cd "$root"
env_file=${CINE_ENV_FILE:-$root/.env}
compose=(docker compose --env-file "$env_file" -f "$root/compose.yaml" -f "$root/compose.override.yaml")
export CINE_BUILD_CONTEXT=.
export CINE_REVISION
CINE_REVISION=$(git rev-parse HEAD)
source_status=$(git status --porcelain --untracked-files=normal)
if [[ -n $source_status ]]; then
    if [[ ${CINE_REQUIRE_VERIFIED_BUILD:-0} == 1 ]]; then
        printf 'A prova da fundação requer um checkout limpo da revisão a verificar.\n' >&2
        exit 1
    fi
    CINE_REVISION=local-unverified
fi

build_cine_images() (
    if [[ $CINE_REVISION != local-unverified ]]; then
        CINE_BUILD_CONTEXT=$(mktemp -d)
        trap 'rm -r -- "$CINE_BUILD_CONTEXT"' EXIT
        git archive "$CINE_REVISION" | tar -xp -C "$CINE_BUILD_CONTEXT"
    fi
    "${compose[@]}" "$@"
)
