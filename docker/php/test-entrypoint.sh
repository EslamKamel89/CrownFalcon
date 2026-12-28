#!/usr/bin/env bash
set -euo pipefail
[[ "$APP_ENV" == testing && "$DB_HOST" == postgres && "$SECONDARY_HOST" == postgres-secondary ]]
[[ "$DB_DATABASE" == crownfalcon_test && "$DB_USERNAME" == test_app && "$REDIS_HOST" == redis ]]
[[ "$PLATFORM_DOMAIN" == localhost && "$DB_CONNECTION" == central && -z "${DB_URL:-}" ]]
[[ "$DB_PASSWORD" != "$SECONDARY_PASSWORD" && -n "$DB_PASSWORD" && -n "$SECONDARY_PASSWORD" ]]
[[ ! -e .env && ! -e bootstrap/cache/config.php ]]
if [[ "$1" == vendor/bin/pest ]]; then
    export SESSION_DRIVER=array
fi
exec "$@"
