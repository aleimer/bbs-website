# Local dev image mirroring IONOS shared hosting: Apache + PHP + .htaccess
FROM php:8.6-apache

# Composer lives only inside this container, never on the host
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apt-get update \
 && apt-get install -y --no-install-recommends unzip libpng-dev libjpeg62-turbo-dev libwebp-dev libonig-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install gd mbstring exif \
 && rm -rf /var/lib/apt/lists/*

# Web root = public/ (on IONOS: point the domain at the public/ folder)
RUN a2enmod rewrite headers \
 && sed -ri 's!/var/www/html!/var/www/site/public!g' /etc/apache2/sites-available/000-default.conf \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf

# Run everything (Apache, CLI scripts, composer) as ONE unprivileged user, like on
# shared hosting. Otherwise files written by CLI runs could not be overwritten by
# the web server (or the other way round). Apache listens on 8080 inside.
RUN sed -ri "s/^Listen 80$/Listen 8080/" /etc/apache2/ports.conf \
 && sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:8080>/" /etc/apache2/sites-available/000-default.conf \
 && chown -R www-data:www-data /var/run/apache2 /var/lock/apache2 /var/log/apache2 /var/www

# Local mail: PHP mail() hands messages to Mailpit (see compose.yaml, web UI on
# http://localhost:8025). On IONOS mail() uses the hosting's own sendmail instead.
COPY --from=axllent/mailpit:v1.34 /mailpit /usr/local/bin/mailpit
RUN printf 'sendmail_path = "/usr/local/bin/mailpit sendmail --smtp-addr mailpit:1025"\n' > /usr/local/etc/php/conf.d/mail.ini

# Upload limits similar to IONOS (64 MB)
RUN printf "upload_max_filesize=64M\npost_max_size=70M\nmemory_limit=256M\n" > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/site
USER www-data
ENV HOME=/tmp COMPOSER_HOME=/tmp/composer
EXPOSE 8080
