#!/usr/bin/env bash
# Run Rector and Pint as CI does. Exits non-zero if either fails.
#
# Usage: scripts/php-lint.sh [--fix] [path...]
#   default  check only (rector --dry-run, pint --test), no files change
#   --fix    apply Rector and Pint changes
#   path...  limit both tools to these files or directories (default: whole repo)
#
# Runs on the host when vendor/ exists and PHP is 8.5+, otherwise inside the
# `musicparty` service of this checkout's Docker Compose project. Set
# COMPOSE_PROJECT_NAME to pick the project explicitly.
set -uo pipefail

repo=$(cd "$(dirname "$0")/.." && pwd)
cd "$repo" || exit 2

fix=0
if [[ ${1:-} == --fix ]]; then
    fix=1
    shift
fi
paths=("$@")

if ((fix)); then
    rector=(vendor/bin/rector process --no-progress-bar)
    pint=(vendor/bin/pint)
else
    rector=(vendor/bin/rector process --dry-run --no-progress-bar)
    pint=(vendor/bin/pint --test)
fi

host_ok() {
    [[ -x vendor/bin/rector && -x vendor/bin/pint ]] &&
        php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);' 2>/dev/null
}

compose_project() {
    if [[ -n ${COMPOSE_PROJECT_NAME:-} ]]; then
        echo "$COMPOSE_PROJECT_NAME"
        return
    fi
    docker compose ls --format json 2>/dev/null |
        jq -r --arg root "$repo/" \
            '.[] | select(.ConfigFiles | split(",") | any(startswith($root))) | .Name' |
        head -n 1
}

if host_ok; then
    run() { "$@"; }
else
    project=$(compose_project)
    if [[ -z $project ]]; then
        echo "php-lint: no usable host PHP 8.5 + vendor/, and no running Compose project for $repo." >&2
        echo "php-lint: start one (docker compose -p <name> up -d) or set COMPOSE_PROJECT_NAME." >&2
        exit 2
    fi
    uid="$(id -u):$(id -g)"
    # Rector's cache lock fails in a root-owned /tmp/cache, so give it a per-user temp dir.
    run() {
        docker compose -p "$project" exec -T -e XDEBUG_MODE=off -e TMPDIR="/tmp/php-lint-$(id -u)" \
            --user "$uid" musicparty sh -c 'mkdir -p "$TMPDIR" && exec "$@"' sh "$@"
    }
fi

status=0

echo "== Rector"
if ! run "${rector[@]}" "${paths[@]}"; then
    status=1
    echo "php-lint: Rector failed" >&2
fi

echo "== Pint"
if ! run "${pint[@]}" "${paths[@]}"; then
    status=1
    echo "php-lint: Pint failed" >&2
fi

if ((status == 0)); then
    echo "php-lint: Rector and Pint passed"
fi
exit "$status"
