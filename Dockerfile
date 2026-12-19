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
