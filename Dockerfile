# DutyBoard images. One Dockerfile, three targets:
#
#   dev  Development. Your copy of the code is mounted in by compose.yaml,
#        so edits show up without rebuilding.
#   app  Production. PHP-FPM with the code and packages built in. The app
#        and worker containers both run it.
#   web  Production. Caddy, serving the public files and passing everything
#        else to the app container. Gets HTTPS certificates by itself.
#
# Build one with, for example: docker build --target app -t dutyboard .
# The release workflow (.github/workflows/release.yml) publishes app and web.

FROM composer:2 AS composer

# ---------------------------------------------------------------------------
# Development
# ---------------------------------------------------------------------------

# Keep this on the PHP version CI tests with (php-version in ci.yml).
# On PHP 8.6, artisan's console output crashes inside nunomaduro/termwind
# (mb_strimwidth in Styles::trimText), so the containers never start.
FROM php:8.6-cli-bookworm AS dev

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev unzip \
    && docker-php-ext-install pdo_pgsql intl zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY docker/entrypoint.sh /usr/local/bin/dutyboard-entrypoint

WORKDIR /var/www/html

# Composer and PHP write caches here, which works for any user ID.
ENV HOME=/tmp

ENTRYPOINT ["dutyboard-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

# ---------------------------------------------------------------------------
# Production: the app (PHP-FPM)
# ---------------------------------------------------------------------------

# Same PHP version as dev and CI, for the same reason.
FROM php:8.6-fpm-bookworm AS app

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev unzip \
    && docker-php-ext-install pdo_pgsql intl zip opcache \
    && rm -rf /var/lib/apt/lists/*

# PHP's recommended production settings, plus DutyBoard's own.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/production/php.ini "$PHP_INI_DIR/conf.d/zz-dutyboard.ini"
COPY docker/production/php-fpm.conf /usr/local/etc/php-fpm.d/zz-dutyboard.conf

COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Packages first, so a code change doesn't reinstall them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader \
    && rm -rf /root/.composer

COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && rm -f /usr/bin/composer \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/production/entrypoint.sh /usr/local/bin/dutyboard-entrypoint

# Everything runs as www-data, not root.
USER www-data

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

EXPOSE 9000

ENTRYPOINT ["dutyboard-entrypoint"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Production: the web server (Caddy)
# ---------------------------------------------------------------------------

FROM caddy:2-alpine AS web

COPY docker/production/Caddyfile /etc/caddy/Caddyfile

# The app's public files, at the same path as in the app container, so Caddy
# serves styles and images itself and tells PHP-FPM which script to run.
COPY --from=app /var/www/html/public /var/www/html/public
