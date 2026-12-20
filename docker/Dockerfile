FROM composer:2 AS composer

FROM php:8.3-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends git libonig-dev libpq-dev unzip \
    && docker-php-ext-install mbstring pdo_mysql pdo_pgsql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY apache.conf /etc/apache2/conf-enabled/simple-api.conf
COPY start.sh /usr/local/bin/simple-api-start

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_VENDOR_DIR=/opt/simple-api/vendor

WORKDIR /var/www/html

CMD ["sh", "/usr/local/bin/simple-api-start"]
