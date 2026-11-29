# PHP 8.4 for development AND as the base of the production image (see docker/ in phase 9).
FROM php:8.4-cli

ARG UID=1000
ARG GID=1000

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip curl postgresql-client qpdf \
        libpq-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libzip-dev libicu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql gd exif intl zip bcmath opcache pcntl sockets \
    && pecl install redis && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN { echo 'memory_limit=512M'; echo 'upload_max_filesize=512M'; echo 'post_max_size=512M'; echo 'max_execution_time=120'; } \
    > /usr/local/etc/php/conf.d/taalim.ini

RUN groupadd -g ${GID} dev && useradd -m -u ${UID} -g ${GID} dev
USER dev
WORKDIR /app
