#!/usr/bin/env bash
set -euo pipefail

cd /var/www
mkdir -p storage/app/public storage/app/avatars storage/app/content storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ ! -f .env ]; then
  cp .env.example .env
fi

if [ -z "${APP_KEY:-}" ]; then
  php artisan key:generate --force || true
fi

php artisan package:discover --ansi || true
php artisan config:clear || true
php artisan route:clear || true

php-fpm -D
exec nginx -g "daemon off;"
