# syntax=docker/dockerfile:1
FROM node:24-bookworm-slim AS node
FROM composer:2 AS composer

FROM php:8.4-apache-bookworm AS php-base
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip libicu-dev libonig-dev libzip-dev \
    && docker-php-ext-install -j2 pdo_mysql bcmath intl zip opcache \
    && a2enmod rewrite headers \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html

FROM php-base AS build
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader
COPY package.json package-lock.json .npmrc ./
RUN npm ci --include=optional
COPY . .
RUN mkdir -p bootstrap/cache storage/app/private storage/app/public \
    storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev \
    && VITE_APP_NAME="Sanggar Kesya" APP_ENV=production APP_DEBUG=false npm run build \
    && test -s public/build/manifest.json && test ! -f public/hot \
    && rm -rf node_modules

FROM php-base AS production
COPY --from=build /var/www/html /var/www/html
COPY deploy/apache/kesya.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/apache/runtime.conf /etc/apache2/conf-available/kesya-runtime.conf
COPY deploy/apache/php.ini /usr/local/etc/php/conf.d/zz-kesya.ini
RUN a2enconf kesya-runtime \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
EXPOSE 80
