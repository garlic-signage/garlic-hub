FROM php:8.4-apache

# Install required packages  at os level
RUN apt-get update && apt-get install -y --no-install-recommends \
    libsqlite3-dev sqlite3 \
    zip \
    unzip \
    libzip-dev \
    libcurl4-openssl-dev \
    libxml2-dev \
    libmagickwand-dev \
    libicu-dev \
    libonig-dev \
    ghostscript \
    ffmpeg \
    cron \
    logrotate \
    libapache2-mod-xsendfile

# Install required PHP extensions
RUN docker-php-ext-install zip intl opcache

# Install webdav for player logs
RUN a2enmod dav dav_fs

# DuckDB writes the reports of the players
COPY bin/install-duckdb.sh /tmp/
RUN bash /tmp/install-duckdb.sh && rm /tmp/install-duckdb.sh

# Install Imagick
RUN pecl install imagick \
    && docker-php-ext-enable imagick

# Install Composer
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# workkdir in the container
WORKDIR /var/www

# copy only composer files
COPY composer.json composer.lock ./

# Install PHP dependencies
RUN composer install --no-dev --no-scripts --no-autoloader
# see dockerignore
COPY . /var/www/
# build the classmap after the sources are copied, otherwise App\ classes are missing
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative
COPY dockerapp-configs/http.conf /etc/apache2/sites-available/000-default.conf
COPY ./dockerapp-configs/php.ini-custom /usr/local/etc/php/conf.d/docker-php-ext-custom.ini
COPY ./dockerapp-configs/policy.xml /etc/ImageMagick-6/policy.xml
COPY ./dockerapp-configs/env.core /var/www/.env
# logrotate ignores a file which others than root may write
COPY ./dockerapp-configs/logrotate.conf /etc/logrotate.d/garlic-hub
RUN chmod 644 /etc/logrotate.d/garlic-hub

RUN chown -R www-data:www-data /var/www/

RUN a2enmod rewrite xsendfile headers # mod_rewrite, mod_xsendfile for delivery.php, mod_headers for the Cache-Control of the scripts

EXPOSE 80

COPY entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/entrypoint.sh
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
