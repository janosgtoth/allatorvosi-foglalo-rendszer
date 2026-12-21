# syntax=docker/dockerfile:1

# PHP 8.5: támogatott stabil ág (Laravel 13: PHP ^8.3). Az alpine-verzió a node-képpel közös (musl-ABI).
FROM php:8.5.14-fpm-alpine3.25 AS app

RUN apk add --no-cache git icu-libs libpq libzip \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libpq-dev libzip-dev \
 && docker-php-ext-install -j"$(nproc)" bcmath intl pcntl pdo_pgsql zip \
 && apk del .build-deps \
 && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

# PHP 8.5-ben az OPcache beépített része a motornak, külön telepítés nem kell (php -m mutatja).
COPY docker/php/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ARG UID=1000
ARG GID=1000
RUN addgroup -g "$GID" app && adduser -D -u "$UID" -G app app \
 && mkdir -p /var/www/html/vendor && chown -R app:app /var/www/html

WORKDIR /var/www/html
USER app

# Vite-konténer: a Wayfinder Vite-bővítmény `php artisan wayfinder:generate`-et futtat, ezért PHP is kell mellé.
FROM app AS node

USER root
RUN apk add --no-cache libatomic libgcc libstdc++
COPY --from=node:26-alpine3.25 /usr/local/bin/node /usr/local/bin/node
COPY --from=node:26-alpine3.25 /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
 && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
 && mkdir -p /var/www/html/node_modules && chown app:app /var/www/html/node_modules
USER app
