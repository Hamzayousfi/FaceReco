#!/bin/sh
set -e

# Containers share one image; only the one started with RUN_MIGRATIONS=true
# migrates (and optionally seeds) so replicas don't race each other.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
    if [ "${RUN_SEEDERS:-false}" = "true" ]; then
        php artisan db:seed --force --no-interaction
    fi
fi

if [ "${APP_ENV:-production}" != "local" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan event:cache
fi

exec "$@"
