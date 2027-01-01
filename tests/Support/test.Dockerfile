FROM crownfalcon-test-php:step03 AS dependencies
WORKDIR /var/www/html
COPY composer.* ./
RUN composer install --prefer-dist --no-progress --no-scripts --no-interaction --no-plugins

FROM node:24-bookworm-slim AS assets
WORKDIR /src
COPY package*.json ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=dependencies /var/www/html/vendor/livewire/flux vendor/livewire/flux
RUN npm run build

FROM dependencies AS bundle
COPY --from=assets /src/public/build public/build
RUN tar -cf /dependencies.tar vendor public/build

FROM scratch
COPY --from=bundle /dependencies.tar /
