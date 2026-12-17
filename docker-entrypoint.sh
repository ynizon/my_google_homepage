#!/bin/sh
# The code comes from the image, everything that must be kept lives in /data, the only volume:
#   /data/.env              settings (APP_KEY, APP_URL...)
#   /data/database.sqlite   users, alarms, Google tokens
#   /data/storage/          pictures (storage/app/pictures/<md5 of the email>/), Google keys
#                           (storage/app/google-calendar/), cache of the events, logs, sessions
# Existing files are never overwritten: they are only created when missing.
set -e

DATA=/data
cd /var/www

# Laravel storage: the folders of the image, the first time
if [ ! -d "$DATA/storage/framework" ]; then
    echo "[entrypoint] creating $DATA/storage"
    mkdir -p "$DATA/storage"
    cp -a storage/. "$DATA/storage/"
fi
mkdir -p "$DATA/storage/app/public" "$DATA/storage/app/pictures" "$DATA/storage/app/google-calendar" \
    "$DATA/storage/framework/cache/data" "$DATA/storage/framework/sessions" \
    "$DATA/storage/framework/views" "$DATA/storage/logs"

# The application reads and writes its data through these links
rm -rf storage
ln -s "$DATA/storage" storage
ln -sf "$DATA/.env" .env

if [ ! -f "$DATA/.env" ]; then
    echo "[entrypoint] creating $DATA/.env"
    cp .env.example "$DATA/.env"
    php artisan key:generate --force
fi
if ! grep -q '^DB_DATABASE=' "$DATA/.env"; then
    printf '\nDB_DATABASE=%s/database.sqlite\n' "$DATA" >> "$DATA/.env"
fi

if [ ! -f "$DATA/database.sqlite" ]; then
    echo "[entrypoint] creating $DATA/database.sqlite"
    touch "$DATA/database.sqlite"
fi

# The caches of the previous start may hold the former settings or code
php artisan optimize:clear

php artisan migrate --force

# Settings, routes, events and views compiled once (restart the container after changing /data/.env)
php artisan optimize

# PHP-FPM runs as www-data: the data and the caches must be its own
# (only the files which are not yet: the pictures are many)
find "$DATA" bootstrap/cache ! -user www-data -exec chown -h www-data {} +

# The users of the NAS edit /data too (shared folder): its files belong to their group, which can write
# (PGID: 100 = "everyone" on QNAP; PHP creates its files group-writable, see docker/start.sh)
PGID="${PGID:-100}"
find "$DATA" ! -group "$PGID" -exec chgrp -h "$PGID" {} +
php /usr/local/bin/docker-permissions.php "$DATA"

exec "$@"
