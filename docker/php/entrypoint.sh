#!/usr/bin/env bash
set -euo pipefail

if [[ "${1:-}" == "php-fpm" ]]; then
    composer install --no-interaction --prefer-dist --no-scripts

    php artisan config:clear --no-interaction

    composer run-script post-autoload-dump --no-interaction

    composer check-platform-reqs

    php-fpm -t

    php artisan migrate --database=central --no-interaction
fi

exec docker-php-entrypoint "$@"
