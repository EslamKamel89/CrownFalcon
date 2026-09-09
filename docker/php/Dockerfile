FROM composer:2.10.3 AS composer

FROM php:8.4.25-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libicu-dev \
    libpq-dev \
    libzip-dev \
    postgresql-client \
    && docker-php-ext-install -j"$(nproc)" \
    bcmath \
    intl \
    pcntl \
    pdo_pgsql \
    pgsql \
    zip \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
    && printf 'memory_limit=512M\n' > "$PHP_INI_DIR/conf.d/99-development.ini" \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

COPY --chmod=755 entrypoint.sh /usr/local/bin/app-entrypoint

WORKDIR /var/www/html

ENTRYPOINT ["app-entrypoint"]

CMD ["php-fpm"]
