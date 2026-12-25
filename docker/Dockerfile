FROM php:8.4-cli
# git and unzip are for Composer; pcntl lets queue workers stop cleanly and enforce timeouts.
# opcache keeps pages fast when the code sits on a Windows drive.
# Web push refuses to work without bcmath: Laravel turns the library's warning into an error.
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev \
    && docker-php-ext-install pdo_pgsql pcntl opcache bcmath \
    && echo 'opcache.enable_cli=1' > /usr/local/etc/php/conf.d/opcache-cli.ini \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer
# Gives the vendor volume in compose.yaml the right owner.
RUN install -d -o 1000 -g 1000 /srv/web/vendor
WORKDIR /srv/web
