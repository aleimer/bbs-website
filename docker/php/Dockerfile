# Local dev image mirroring IONOS shared hosting: Apache + PHP + .htaccess
FROM php:8.6-apache

# Composer lives only inside this container, never on the host
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apt-get update \
 && apt-get install -y --no-install-recommends unzip libpng-dev libjpeg62-turbo-dev libwebp-dev libonig-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install gd mbstring \
 && rm -rf /var/lib/apt/lists/*

# Web root = public/ (on IONOS: point the domain at the public/ folder)
RUN a2enmod rewrite headers \
 && sed -ri 's!/var/www/html!/var/www/site/public!g' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf

WORKDIR /var/www/site
