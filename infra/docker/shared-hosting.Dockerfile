# Web SINORA seperti di shared hosting (ADR-003, C5.1): Apache + PHP 8.3 dengan ekstensi
# yang umum tersedia di hosting dan dibutuhkan Laravel + DomPDF. Sengaja TANPA redis,
# pcntl, Node, Chromium, ffmpeg, dan composer. Daftar ekstensi disesuaikan setelah IS-09.
FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql gd intl zip bcmath exif \
    && rm -rf /var/lib/apt/lists/*

# DocumentRoot ke public/ seperti hosting Laravel, dengan .htaccess aktif.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && a2enmod rewrite

# apps/web dipasang dari host. Di Linux/WSL samakan UID/GID www-data dengan pemilik berkas
# (WEB_UID/WEB_GID di infra/.env) agar Apache dapat menulis storage/ dan bootstrap/cache.
ARG WEB_UID=33
ARG WEB_GID=33
RUN if [ "$WEB_UID" != 33 ] || [ "$WEB_GID" != 33 ]; then \
        groupmod -o -g "$WEB_GID" www-data && usermod -o -u "$WEB_UID" -g "$WEB_GID" www-data; \
    fi

COPY shared-hosting/php.ini /usr/local/etc/php/conf.d/zz-shared-hosting.ini
COPY shared-hosting/sinora-cron.sh /usr/local/bin/sinora-cron
