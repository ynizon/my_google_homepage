#!/bin/sh
# PHP-FPM (the application), then nginx (the web server) in the foreground
set -e
# Files created by PHP stay writable by the group of /data (the users of the NAS)
umask 0002
php-fpm -D
exec nginx -g 'daemon off;'
