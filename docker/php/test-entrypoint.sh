#!/usr/bin/env bash
set -euo pipefail

if [[ "${TEST_STACK:-}" != "crownfalcon-tests" || "${APP_ENV:-}" != "testing" ]]; then
    echo 'Refusing to start outside the isolated test stack.' >&2
    exit 1
fi

if [[ "${1:-}" == "worker-central" || "${1:-}" == "worker-tenant" ]]; then
    trap 'exit 0' TERM INT QUIT
    worker_name="$1"
    shift
    while [[ ! -f /work/step11-workers-enabled ]]; do
        touch "/work/${worker_name}-paused"
        sleep 0.1
    done
    rm -f "/work/${worker_name}-paused"
fi

if [[ "${1:-}" == "php-fpm" ]]; then
    mkdir -p /var/www/html /work
    rm -f /work/step11-workers-enabled /work/worker-central-paused /work/worker-tenant-paused
    tar -C /source \
        --exclude='./.git' --exclude='./.env*' --exclude='./auth.json' \
        --exclude='./node_modules' --exclude='./storage' \
        --exclude='./bootstrap/cache' --exclude='./public/hot' \
        --exclude='./public/storage' --exclude='./.phpunit.cache' \
        -cf - . | tar -C /var/www/html -xf -
    cd /var/www/html
    mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs storage/app/private storage/app/public
    : > .env
    printf 'crownfalcon-tests\n' > /work/test-environment
    chown -R www-data:www-data /var/www/html /work
fi

cd /var/www/html
php tests/bootstrap.php
exec app-entrypoint "$@"
