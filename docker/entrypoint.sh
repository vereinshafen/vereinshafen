#!/bin/sh
set -e

# A failed update stops the container with its message.
php /app/bin/console vereinshafen:update || exit 1

exec docker-php-entrypoint "$@"
