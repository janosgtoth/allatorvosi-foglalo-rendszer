# syntax=docker/dockerfile:1

# Bemutatópéldány (README „Demó Railway-en”): produkciós kép, a kód, a vendor és a public/build a képben.
# Egy Dockerfile két képhez, a DEMO_SERVICE build-argumentum választja ki az utolsó lépcsőt:
#   app (alapérték): PHP-FPM; ugyanez a kép fut a queue, a scheduler és a reverb szolgáltatásban más indítóparanccsal;
#   web: Caddy a demó Caddyfile-jával és a public/ statikus fájljaival.
# A Railway a szolgáltatás változóit csak ARG-ként deklarálva adja át a buildnek (DEMO_SERVICE, VITE_REVERB_APP_KEY).
ARG DEMO_SERVICE=app

# A fejlesztői képpel (docker/php/Dockerfile) azonos PHP- és alpine-verzió.
FROM php:8.5.14-fpm-alpine3.25 AS php

RUN apk add --no-cache icu-libs libpq libzip \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libpq-dev libzip-dev \
 && docker-php-ext-install -j"$(nproc)" bcmath intl pcntl pdo_pgsql zip \
 && apk del .build-deps \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
WORKDIR /var/www/html

# Függőségek és frontend-build. A Wayfinder Vite-bővítménye artisant futtat, ezért itt PHP és vendor is kell.
FROM php AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:26-alpine3.25 /usr/local/bin/node /usr/local/bin/node
COPY --from=node:26-alpine3.25 /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN apk add --no-cache libatomic libgcc libstdc++ \
 && ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction

# A böngésző a Reverb kulcsát a buildbe égetve kapja (resources/js/lib/echo.ts); nem titok, a REVERB_APP_KEY értéke.
ARG VITE_REVERB_APP_KEY
ENV VITE_APP_NAME="Minta Rendelő" VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY}
RUN test -n "$VITE_REVERB_APP_KEY" || { echo 'HIBA: a VITE_REVERB_APP_KEY build-argumentum üres.'; exit 1; } \
 && npm run build \
 && rm -rf node_modules public/hot

FROM php AS app

COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html
USER www-data

FROM caddy:2.11-alpine AS web

COPY docker/demo/Caddyfile /etc/caddy/Caddyfile
COPY --from=build /var/www/html/public /var/www/html/public

FROM ${DEMO_SERVICE}
