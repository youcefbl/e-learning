# Production image: FrankenPHP (Caddy + PHP 8.4) serving Laravel, with built assets.
# The same image runs web, Horizon (queues), the scheduler and Reverb.

FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs

FROM node:26-alpine AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
# Tailwind scans app/Filament and the views; the admin theme imports Filament's CSS from vendor.
COPY --from=vendor /build/vendor/filament ./vendor/filament
COPY resources ./resources
COPY app ./app
COPY vite.config.ts vite.pdfjs.ts tsconfig.json ./
RUN npm run build

FROM dunglas/frankenphp:1-php8.4-bookworm
RUN install-php-extensions pdo_pgsql pgsql redis intl zip bcmath opcache pcntl gd sockets \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 # qpdf stamps each student's copy of a PDF (PdfStamper).
 && apt-get update && apt-get install -y --no-install-recommends curl libcap2-bin qpdf && rm -rf /var/lib/apt/lists/* \
 # Lets the non-root user bind ports 80/443.
 && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp
COPY docker/prod/php.ini $PHP_INI_DIR/conf.d/zz-taalim.ini
COPY docker/prod/Caddyfile /etc/frankenphp/Caddyfile
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY --from=vendor /build/vendor ./vendor
COPY . .
COPY --from=assets /build/public/build ./public/build
# Writable folders are created here: the build context only carries source (see .dockerignore).
RUN mkdir -p storage/app/public storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && composer dump-autoload --optimize --no-dev --classmap-authoritative \
 && php artisan package:discover --ansi \
 && php artisan filament:assets \
 && chown -R www-data:www-data storage bootstrap/cache /data /config

COPY --chmod=755 docker/prod/entrypoint.sh /usr/local/bin/taalim-entrypoint
USER www-data
EXPOSE 80 443
ENTRYPOINT ["taalim-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
