FROM composer:2.11 AS composer

FROM dunglas/frankenphp:1.14.3-php8.5 AS base
RUN install-php-extensions intl pdo_pgsql zip
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
# A changed module file is in use from the next request.
RUN echo 'opcache.revalidate_freq=0' > "$PHP_INI_DIR/conf.d/zz-revalidate.ini"
# Cron expressions of scheduled tasks are read in German time.
RUN echo 'date.timezone = Europe/Berlin' > "$PHP_INI_DIR/conf.d/zz-timezone.ini"
# Upload limit of a module archive (20 MB); errors go to the log, never into the page.
RUN printf '%s\n' 'upload_max_filesize = 20M' 'post_max_size = 21M' 'display_errors = Off' 'log_errors = On' \
    > "$PHP_INI_DIR/conf.d/zz-limits.ini"
WORKDIR /app
RUN mkdir -p var/lock

# PHP and Composer for development; the code is mounted, run it with scripts/php (see compose.tools.yaml).
FROM base AS tools
RUN apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*
ENV COMPOSER_HOME=/tmp/composer

# The image that is delivered.
FROM base AS app
ENV APP_ENV=prod
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-progress
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative
CMD ["sh", "-c", "php bin/console app:check-settings && exec frankenphp run --config /etc/frankenphp/Caddyfile"]
