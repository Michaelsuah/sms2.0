# syntax=docker/dockerfile:1.7
# AfroLandTech SMS 2.0 — one image, three roles: php-fpm (app), queue worker, scheduler.
# Versions are recorded in docs/adr/0001-runtime-versions.md.
ARG PHP_VERSION=8.4.28
ARG COMPOSER_VERSION=2.11.3
FROM composer:${COMPOSER_VERSION} AS composer

FROM php:${PHP_VERSION}-fpm-bookworm AS base
ARG UID=1000
ARG GID=1000
ARG PHPREDIS_VERSION=6.3.0
# procps provides pgrep for the queue/scheduler health checks.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends git unzip procps \
        libzip-dev libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip gd bcmath opcache pcntl exif; \
    pecl install redis-${PHPREDIS_VERSION}; docker-php-ext-enable redis; \
    rm -rf /var/lib/apt/lists/* /tmp/pear
COPY --from=composer /usr/bin/composer /usr/bin/composer
RUN groupadd -g ${GID} app && useradd -u ${UID} -g app -m -s /bin/bash app \
    && mkdir -p /var/www/html && chown app:app /var/www/html
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
WORKDIR /var/www/html
USER app

FROM base AS dev
ARG XDEBUG_VERSION=3.5.3
USER root
RUN pecl install xdebug-${XDEBUG_VERSION} && docker-php-ext-enable xdebug && rm -rf /tmp/pear
COPY docker/php/xdebug.ini /usr/local/etc/php/conf.d/zz-xdebug.ini
USER app

# Not used for deployment until Prompt 43 compares native services with containers (ADR pending).
FROM base AS prod
COPY --chown=app:app . /var/www/html
RUN composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
