#!/bin/sh
# Config, routes, views and events are cached at container start (they need the runtime .env).
set -e
php artisan optimize --quiet
php artisan filament:optimize --quiet 2>/dev/null || true
exec "$@"
