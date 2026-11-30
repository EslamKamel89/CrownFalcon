#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."

project="crownfalcon-step44-outage-$(date +%s)-$$"
token="$(openssl rand -hex 6)"
worker_log="$(mktemp -t crownfalcon-step44-worker.XXXXXXXX)"
worker_process=

compose() {
    docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
}

cleanup() {
    local result=$?
    trap - EXIT
    if [[ "$result" -ne 0 ]]; then
        cat "$worker_log"
        compose logs --no-color --tail 40 app postgres-secondary || true
    fi
    compose down --volumes --remove-orphans || result=1
    if [[ -n "$worker_process" ]]; then
        kill "$worker_process" 2>/dev/null || true
        wait "$worker_process" 2>/dev/null || true
    fi
    rm -f "$worker_log"
    exit "$result"
}

phase() {
    local operation="$1" expected="$2" output
    output="$(compose exec -T --user www-data app php tests/Support/check-tenant-server-outage.php "$operation" "$token" 2>&1)" ||
        { printf '%s\n' "$output"; return 1; }
    printf '%s\n' "$output"
    [[ "$output" == *"$expected"* ]]
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
printf 'Disposable outage project %s\n' "$project"
compose config --quiet
compose up --no-build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

app_before="$(compose ps -q app)"
primary_before="$(compose ps -q postgres)"
[[ -n "$app_before" && -n "$primary_before" ]]
phase prepare 'PASS: healthy tenants and baseline job prepared'

compose exec -T --user www-data app php tests/Support/check-tenant-server-outage.php worker "$token" >"$worker_log" 2>&1 &
worker_process=$!
phase baseline 'PASS: worker used secondary before the outage'

compose stop postgres-secondary
test -z "$(compose ps --status running -q postgres-secondary)"
test "$(compose ps -q app)" = "$app_before"
test "$(compose ps -q postgres)" = "$primary_before"
kill -0 "$worker_process"
phase outage 'PASS: secondary failures stayed isolated and the original worker processed primary'

compose up --no-build -d --wait --wait-timeout 90 postgres-secondary
test "$(compose ps -q app)" = "$app_before"
test "$(compose ps -q postgres)" = "$primary_before"
kill -0 "$worker_process"
phase recover 'PASS: maintenance, requests, provisioning retry, and the original worker recovered on secondary'

wait "$worker_process"
worker_process=
cat "$worker_log"
rg -F 'PASS: one worker completed four attempts' "$worker_log"

compose down --volumes --remove-orphans
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
rm -f "$worker_log"
trap - EXIT INT TERM
printf 'PASS: removed %s\n' "$project"
