# syntax=docker/dockerfile:1

# Runtime: FrankenPHP with the PHP extensions. The installation image is built
# from this stage and contains no Composer, git or unzip.
FROM dunglas/frankenphp:1.14-php8.5-trixie AS runtime

RUN install-php-extensions pdo_pgsql pdo_mysql intl zip bcmath gd pcntl

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-vereinshafen.ini

ENV PHP_BINARY=/usr/local/bin/php

WORKDIR /app

# Base: the runtime with the tools. The development tools (tests, linter) run
# in this stage with the repository mounted.
FROM runtime AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip git \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1

# Build: the sources with the production dependencies and the compiled assets.
FROM base AS build

ARG VERSION=""
COPY --exclude=docker . /app
# Symfony needs a .env file to exist; the settings come from the environment.
RUN touch /app/.env && composer install --no-dev --no-interaction --no-progress --optimize-autoloader --no-scripts
# Writes the release version into src/Version.php; without VERSION the file stays as it is.
RUN if [ -n "$VERSION" ]; then \
        printf '%s' "$VERSION" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$' \
            || { echo "VERSION must look like X.Y.Z or X.Y.Z-suffix, got: $VERSION" >&2; exit 1; }; \
        sed -i "s/CURRENT = '[^']*'/CURRENT = '$VERSION'/" src/Version.php \
            && grep -q "CURRENT = '$VERSION'" src/Version.php; \
    fi
RUN APP_ENV=prod APP_SECRET=build-time-placeholder APP_URL=http://localhost \
    DATABASE_URL="postgresql://u:p@localhost:5432/d?serverVersion=19&charset=utf8" \
    sh -c "bin/console importmap:install && bin/console asset-map:compile && bin/console cache:warmup" \
    && mkdir -p /app/var/data /app/var/data/modules /app/var/share

# Archive: the release archive for hosting without a command line, written to
# /release/vereinshafen-<version>.zip.
FROM base AS archive

ARG VERSION=""
COPY . /app
# Symfony needs a .env file to exist while building; the archive does not contain it.
RUN touch /app/.env && composer install --no-dev --no-interaction --no-progress --optimize-autoloader --no-scripts
# Writes the release version into src/Version.php; without VERSION the file stays as it is.
RUN if [ -n "$VERSION" ]; then \
        printf '%s' "$VERSION" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$' \
            || { echo "VERSION must look like X.Y.Z or X.Y.Z-suffix, got: $VERSION" >&2; exit 1; }; \
        sed -i "s/CURRENT = '[^']*'/CURRENT = '$VERSION'/" src/Version.php \
            && grep -q "CURRENT = '$VERSION'" src/Version.php; \
    fi
RUN APP_ENV=prod APP_SECRET=build-time-placeholder APP_URL=http://localhost \
    DATABASE_URL="mysql://u:p@localhost:3306/d?serverVersion=11.8.0-MariaDB&charset=utf8mb4" \
    sh -c "bin/console importmap:install && bin/console asset-map:compile" \
    && php docker/release-archive.php /app /release

# Archive export: only the zip, for `--output`.
FROM scratch AS archive-export

COPY --from=archive /release/ /

# App: the installation image; the built application belongs to www-data.
FROM runtime AS app

# COPY leaves the owner of a directory that already exists as it is.
RUN chown -R www-data:www-data /app /data /config
COPY --from=build --chown=www-data:www-data /app /app
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/vereinshafen-entrypoint
COPY --chmod=755 docker/cron.sh /usr/local/bin/vereinshafen-cron

ENV APP_ENV=prod \
    APP_SHARE_DIR=/app/var/share \
    SERVER_NAME=:8080

USER www-data
EXPOSE 8080
ENTRYPOINT ["vereinshafen-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]

# Hosting: stand-in for a shared host without a command line. Apache with mod_php, .htaccess files honoured,
# the functions a hoster disables switched off, and the release archive unpacked as it is into the web directory.
FROM php:8.5-apache AS hosting

COPY --from=dunglas/frankenphp:1.14-php8.5-trixie /usr/local/bin/install-php-extensions /usr/local/bin/
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions pdo_mysql pdo_pgsql intl zip bcmath gd \
    && a2enmod rewrite \
    && printf '<Directory /var/www/>\n    AllowOverride All\n</Directory>\n' > /etc/apache2/conf-available/hosting.conf \
    && a2enconf hosting \
    && sed -i 's/Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf

COPY docker/hosting/php.ini /usr/local/etc/php/conf.d/zz-hosting.ini

COPY --from=archive /release/ /tmp/release/
RUN rm -rf /var/www/html/* \
    && unzip -q /tmp/release/vereinshafen-*.zip -d /tmp/unpacked \
    && cp -a /tmp/unpacked/vereinshafen/. /var/www/html/ \
    && rm -rf /tmp/release /tmp/unpacked \
    && chown -R www-data:www-data /var/www/html

EXPOSE 8080
