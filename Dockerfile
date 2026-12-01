FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev libxml2-dev \
    && if ! php -m | grep -qi '^dom$'; then docker-php-ext-install dom; fi \
    && if ! php -m | grep -qi '^mbstring$'; then docker-php-ext-install mbstring; fi \
    && docker-php-ext-install pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html

EXPOSE 80
