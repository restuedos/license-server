#!/bin/sh
set -e
cd /var/www/html

if [ "${APP_ENV:-local}" = "production" ]; then
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
  php artisan event:cache 2>/dev/null || true
fi

php artisan migrate --graceful --force

exec php artisan serve --host=0.0.0.0 --port=8080
