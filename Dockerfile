FROM php:8.6-fpm

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git unzip zip nginx tzdata sqlite3 libsqlite3-dev libzip-dev nodejs npm vim \
    && docker-php-ext-install pdo pdo_sqlite
# (OPcache is part of PHP since 8.5: nothing to install, it is set in docker/php.ini)

# PHP (OPcache) and PHP-FPM settings, nginx site
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-homepage.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-homepage.conf
COPY docker/nginx.conf /etc/nginx/sites-available/default

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# The application lives in the image: to update, pull the new image and recreate the container
ENV COMPOSER_ALLOW_SUPERUSER=1
# (from /: the base image works in /var/www/html, which this removes)
RUN cd / && rm -rf /var/www && git clone https://github.com/ynizon/my_google_homepage.git /var/www

WORKDIR /var/www

# Install dependencies (with a class map: faster autoload)
RUN composer install --no-interaction --optimize-autoloader --no-dev

# Install JS dependencies and compile the assets (no Vite dev server in the container)
RUN npm install --legacy-peer-deps && npm run build

# Dates and times of the calendar events in Paris time
RUN ln -sf /usr/share/zoneinfo/Europe/Paris /etc/localtime && echo "Europe/Paris" > /etc/timezone

# Link the application to /data (.env, database, pictures, Google keys, logs) and migrate, at startup
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY docker/start.sh /usr/local/bin/docker-start.sh
COPY docker/permissions.php /usr/local/bin/docker-permissions.php
RUN chmod +x /usr/local/bin/docker-entrypoint.sh /usr/local/bin/docker-start.sh

# The only folder to share: everything that must be kept
VOLUME /data

# Watchtower on the NAS redeploys the container when a new image is published
LABEL com.centurylinklabs.watchtower.enable="true"

EXPOSE 80

ENTRYPOINT ["docker-entrypoint.sh"]

# PHP-FPM and nginx
CMD ["docker-start.sh"]
