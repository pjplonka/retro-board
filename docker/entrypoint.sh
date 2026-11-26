#!/bin/sh
set -e

cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
    exit 1
fi

# The SQLite database lives on the persistent volume.
mkdir -p "$(dirname "$DB_DATABASE")"
[ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"

php artisan migrate --force
php artisan optimize

chown -R www-data:www-data "$(dirname "$DB_DATABASE")" storage bootstrap/cache

exec supervisord -c /etc/supervisord.conf
