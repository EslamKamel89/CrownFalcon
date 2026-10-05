#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."

project="crownfalcon-step12-$(date +%s)-$$"
compose() {
    docker compose -p "$project" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        echo "Failed: retained test volumes for project $project." >&2
        echo "After diagnosis, delete only that project's volumes with:" >&2
        echo "docker compose -p $project -f docker-compose.testing.yaml down --volumes --remove-orphans" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable project: %s\n' "$project"

compose config --quiet
if [[ "${1:-}" == "--skip-build" && $# -eq 1 ]]; then
    compose up -d --wait --wait-timeout 240
elif [[ $# -eq 0 ]]; then
    compose up --build -d --wait --wait-timeout 240
else
    echo "Usage: bash tests/Support/check-infrastructure.sh [--skip-build]" >&2
    exit 2
fi
compose exec -T --user www-data app php tests/Support/infrastructure-check.php prepare

before_central="$(compose ps -q worker-central)"
before_tenant="$(compose ps -q worker-tenant)"
[[ -n "$before_central" && -n "$before_tenant" ]]
# Preserve every named volume while replacing all service containers.
compose down --remove-orphans
compose up -d --wait --wait-timeout 240
after_central="$(compose ps -q worker-central)"
after_tenant="$(compose ps -q worker-tenant)"
[[ -n "$after_central" && "$after_central" != "$before_central" ]]
[[ -n "$after_tenant" && "$after_tenant" != "$before_tenant" ]]
echo 'PASS: both worker container IDs changed'
compose exec -T --user www-data app php tests/Support/infrastructure-check.php verify

# An isolated one-off container has no existing FPM listener.
# Its child uses the real app entrypoint, with intentionally invalid test credentials.
compose run --rm --no-deps app php tests/Support/infrastructure-check.php failure

# The standalone persistence fixture intentionally survives across processes.
# Delete only this script's disposable project data before running Pest.
compose down --volumes --remove-orphans
compose run --rm tests php artisan test --compact --fail-on-skipped
printf 'PASS: fresh setup, persistence, container recreation, failed startup and complete regression\n'
