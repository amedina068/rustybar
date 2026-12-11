#!/bin/sh
# Prepares rustybar after the migrations.
#
# The serversideup/php entrypoint runs each script in /etc/entrypoint.d in
# version order. This script runs after 50-laravel-automations.sh, so the
# migrations are complete. Set RUSTYBAR_PREPARE_ON_START=false to skip the
# preparation. The rotation of the setup token always runs.
#
# The s6 service rustybar-ready prints the setup URL when the web server
# answers. That line is the last line of the boot log.

# Make a new setup token on each start, before the web server starts. A
# setup URL from an old log stops working. The ready service prints the new
# URL.
php /var/www/html/artisan rustybar:setup-url --rotate --no-ansi > /dev/null 2>&1 \
    || echo "⚠️ rustybar cannot make a new setup token. The old setup URL still works."

if [ "${RUSTYBAR_PREPARE_ON_START:-false}" != "true" ]; then
    exit 0
fi

# Create the storage link when it is missing.
php /var/www/html/artisan rustybar:install --prepare --no-interaction
