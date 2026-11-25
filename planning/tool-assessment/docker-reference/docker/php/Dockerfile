# syntax=docker/dockerfile:1.7
# Reference image for AfroLandTech SMS 2.0 — one image, three roles (php-fpm, queue, scheduler).
# PHP_VERSION must satisfy the Laravel version pinned in Prompt 00 (Laravel 13 requires >= 8.3).
ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-fpm-bookworm AS base
ARG UID=1000
ARG GID=1000
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev default-mysql-client; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip gd bcmath opcache pcntl exif; \
    pecl install redis; docker-php-ext-enable redis; \
    apt-get purge -y --auto-remove; rm -rf /var/lib/apt/lists/* /tmp/pear
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN groupadd -g ${GID} app && useradd -u ${UID} -g app -m -s /bin/bash app
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
WORKDIR /var/www/html
USER app

FROM base AS dev
USER root
RUN pecl install xdebug && docker-php-ext-enable xdebug && rm -rf /tmp/pear
COPY docker/php/xdebug.ini /usr/local/etc/php/conf.d/zz-xdebug.ini
USER app

FROM base AS prod
COPY --chown=app:app . /var/www/html
RUN composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
