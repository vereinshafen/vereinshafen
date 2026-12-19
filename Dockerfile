# syntax=docker/dockerfile:1

# Base: the runtime with the PHP extensions and Composer. The development
# tools (tests, linter) run in this stage with the repository mounted.
FROM dunglas/frankenphp:1.14-php8.5-trixie AS base

RUN install-php-extensions pdo_pgsql pdo_mysql intl zip bcmath gd \
    && apt-get update \
    && apt-get install -y --no-install-recommends unzip git \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    PHP_BINARY=/usr/local/bin/php

WORKDIR /app

# App: the installation image with the sources and the production dependencies.
FROM base AS app

COPY . /app
# Symfony needs a .env file to exist; the settings come from the environment.
RUN touch /app/.env && composer install --no-dev --no-interaction --no-progress --optimize-autoloader --no-scripts \
    && APP_ENV=prod APP_SECRET=build-time-placeholder APP_URL=http://localhost \
       DATABASE_URL="postgresql://u:p@localhost:5432/d?serverVersion=19&charset=utf8" \
       sh -c "bin/console importmap:install && bin/console asset-map:compile && bin/console cache:warmup" \
    && mkdir -p /app/var/data /app/var/share \
    && chown -R www-data:www-data /app /data /config

COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/vereinshafen-entrypoint

ENV APP_ENV=prod \
    APP_SHARE_DIR=/app/var/share \
    SERVER_NAME=:8080

USER www-data
EXPOSE 8080
ENTRYPOINT ["vereinshafen-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
