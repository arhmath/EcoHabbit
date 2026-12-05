#!/bin/sh
set -e

# Ensure storage directories exist (useful when mounting named volumes)
mkdir -p /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/framework/cache \
         /var/www/html/storage/app/public \
         /var/www/html/storage/logs

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Create storage symlink if not exists
php artisan storage:link --force || true

# Cache configuration, routes, and views for staging/production performance
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"