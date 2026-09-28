# syntax=docker/dockerfile:1
# Image rilis web SINORA (C5.2, ADR-003): kode + vendor + aset jadi dalam satu image
# ala shared hosting. Node hanya dipakai di tahap build; image akhir tanpa Node,
# Chromium, ffmpeg, redis, dan pcntl.
#
#   docker build -f infra/docker/web.Dockerfile -t sinora-web .      # konteks = root repo
#
# Isi konteks dibatasi oleh web.Dockerfile.dockerignore (hanya apps/web).

# --- 1. Dependensi PHP (tanpa dev). Ekstensi diperiksa di image akhir, bukan di sini.
FROM composer:2 AS vendor
WORKDIR /app
COPY apps/web/composer.json apps/web/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader --ignore-platform-req=ext-*
COPY apps/web/ ./
RUN composer dump-autoload --no-dev --optimize --no-scripts

# --- 2. Aset Vite. CSS mengimpor gaya Flux dari vendor/, jadi vendor disalin dulu.
FROM node:22-slim AS assets
WORKDIR /app
COPY apps/web/package.json apps/web/package-lock.json apps/web/.npmrc ./
RUN npm ci --no-audit --no-fund
COPY apps/web/ ./
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# --- 3. Runtime ala shared hosting: Apache + PHP 8.3 (samakan ekstensi dengan
#        shared-hosting.Dockerfile; disesuaikan setelah IS-09).
FROM php:8.3-apache AS runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql gd intl zip bcmath exif \
    && rm -rf /var/lib/apt/lists/*
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && a2enmod rewrite
COPY infra/docker/shared-hosting/php.ini /usr/local/etc/php/conf.d/zz-shared-hosting.ini
COPY infra/docker/shared-hosting/sinora-cron.sh /usr/local/bin/sinora-cron

WORKDIR /var/www/html
COPY --chown=www-data:www-data apps/web/ ./
COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build
# package:discover dilewati di tahap vendor (--no-scripts); jalankan di sini dengan PHP 8.3.
RUN php artisan package:discover --ansi \
    && chown -R www-data:www-data bootstrap/cache storage
