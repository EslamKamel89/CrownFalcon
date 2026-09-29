#!/usr/bin/env bash
set -euo pipefail

mkdir -p /var/www/html /work

# Copy code and dependencies, excluding development state and credentials.
tar -C /source \
    --exclude='./.git' --exclude='./.env*' --exclude='./auth.json' \
    --exclude='./node_modules' --exclude='./storage' \
    --exclude='./bootstrap/cache' --exclude='./public/build' \
    --exclude='./public/hot' --exclude='./public/storage' \
    --exclude='./.phpunit.cache' \
    -cf - . | tar -C /var/www/html -xf -

cd /var/www/html

mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs storage/app/private storage/app/public

printf 'crownfalcon-tests\n' > /work/test-environment

# Laravel expects this file; configuration comes from Compose.
: > .env

php tests/bootstrap.php
exec php "$@"
