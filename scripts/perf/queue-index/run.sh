#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
repo=$(git rev-parse --show-toplevel)
user="$(id -u):$(id -g)"

docker build -f "$repo/docker/production/Dockerfile" -t musicparty:perf "$repo"
docker build -t musicparty:perf-probe image
docker compose up -d
until curl -sf -o /dev/null -H 'Host: perf.test:18552' http://127.0.0.1:18552/api/v1/ping; do sleep 2; done
docker compose exec --user "$user" app php artisan migrate --force
docker compose exec --user "$user" app php artisan db:seed --force
docker compose exec --user "$user" app php /perf/seed.php
node load.mjs "${SECONDS_TO_RUN:-180}" 1
