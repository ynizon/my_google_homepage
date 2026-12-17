#!/bin/sh
# PHP-FPM (the application), then nginx (the web server) in the foreground
set -e
php-fpm -D
exec nginx -g 'daemon off;'
