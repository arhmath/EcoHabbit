#!/bin/sh
set -e

# Siapkan folder & file SQLite di named volume jika belum ada
mkdir -p /var/www/html/database_data
if [ ! -f /var/www/html/database_data/database.sqlite ]; then
    touch /var/www/html/database_data/database.sqlite
fi
chown -R www-data:www-data /var/www/html/database_data

# Ensure storage directories exist
mkdir -p /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/framework/cache \
         /var/www/html/storage/app/public \
         /var/www/html/storage/logs

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Create storage symlink if not exists
php artisan storage:link --force || true

# Cache configuration, routes, and views
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"