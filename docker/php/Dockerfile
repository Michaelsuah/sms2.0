# syntax=docker/dockerfile:1.7
# AfroLandTech SMS 2.0 — one image, three roles: php-fpm (app), queue worker, scheduler.
# Versions are recorded in docs/adr/0001-runtime-versions.md. Alpine base: docs/adr/0003-quality-gates-and-ci.md
# (Trivy HIGH/CRITICAL gate: our image on Debian bookworm had 249 unfixed findings; on Alpine, 0 after apk upgrade).
# Base images are pinned by tag and digest (security review S-5); refresh both monthly (dependency policy).
FROM composer:2.11.3@sha256:4e5f671c4a5784b422c20fcb993a38da96529438889dbce40be27c452d18dd6d AS composer

FROM php:8.4.28-fpm-alpine@sha256:c0e41e0c856bf97b2e749f40a804031ce938d0d496c4c7d91ad416d993172826 AS base
ARG UID=1000
ARG GID=1000
ARG PHPREDIS_VERSION=6.3.0
# Date of the last Alpine security refresh. Changing it rebuilds the layer below, so `apk upgrade` really runs instead of
# a cached layer being reused (CI layer cache). Bump it when the Trivy image gate reports a fixed Alpine package
# (2026-12-01: openssl/libssl3/libcrypto3 3.5.9-r2, CVE-2026-124709; 2026-12-02: 3.5.10-r0, CVE-2026-107494;
# 2026-12-10: sqlite-libs 3.54.1-r0, CVE-2026-119373/119374/119379).
ARG APK_SECURITY_REFRESH=2026-12-10
# apk upgrade applies Alpine security fixes released after the base image was published (Trivy image gate).
# bash: make shell; procps: pgrep for the queue/scheduler health checks; icu-data-full: ICU data for every locale
# (Alpine ships English-only ICU data by default; code review S-7).
RUN set -eux; \
    echo "Alpine security refresh ${APK_SECURITY_REFRESH}"; \
    apk upgrade --no-cache; \
    apk add --no-cache bash git unzip procps libzip icu-libs icu-data-full libpng libjpeg-turbo freetype; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS libzip-dev icu-dev libpng-dev libjpeg-turbo-dev freetype-dev linux-headers; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip gd bcmath opcache pcntl exif; \
    pecl install redis-${PHPREDIS_VERSION}; docker-php-ext-enable redis; \
    apk del --no-network .build-deps; \
    rm -rf /tmp/pear
COPY --from=composer /usr/bin/composer /usr/bin/composer
# Reuse an existing group with the host GID (for example on CI runners) instead of failing.
RUN set -eux; \
    group="$(getent group "${GID}" | cut -d: -f1)"; \
    if [ -z "$group" ]; then addgroup -g "${GID}" app; group=app; fi; \
    adduser -D -u "${UID}" -G "$group" -s /bin/bash app; \
    mkdir -p /var/www/html && chown app:"$group" /var/www/html
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
WORKDIR /var/www/html
USER app

FROM base AS dev
ARG XDEBUG_VERSION=3.5.3
USER root
RUN set -eux; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers; \
    pecl install xdebug-${XDEBUG_VERSION}; docker-php-ext-enable xdebug; \
    apk del --no-network .build-deps; \
    rm -rf /tmp/pear
COPY docker/php/xdebug.ini /usr/local/etc/php/conf.d/zz-xdebug.ini
USER app

# Not used for deployment until Prompt 43 compares native services with containers (ADR pending).
FROM base AS prod
COPY --chown=app:app . /var/www/html
RUN composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
