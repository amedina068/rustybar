# The laravel-12 case: a new laravel/laravel 12 app with sentry/sentry-laravel.
# The build context is compat/cases. COMPAT_LATEST=1 installs the latest SDK
# and the latest Laravel 12 framework.
FROM php:8.4.27-cli-trixie

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip \
    && rm -rf /var/lib/apt/lists/*

RUN composer create-project laravel/laravel:12.12.2 /app --no-install --no-scripts --no-interaction --quiet
WORKDIR /app
COPY laravel-12/composer.json laravel-12/composer.lock ./
ARG COMPAT_LATEST=0
RUN if [ "$COMPAT_LATEST" = "1" ]; then \
        composer require --no-update --no-interaction 'sentry/sentry-laravel:*' \
        && composer update --no-dev --no-scripts --no-interaction --no-progress; \
    else \
        composer install --no-dev --no-scripts --no-interaction --no-progress; \
    fi

COPY _laravel/common/ ./
COPY _laravel/sentry/ ./
COPY _laravel/patch.php _laravel/run.sh /compat/_laravel/
RUN composer dump-autoload --optimize --no-interaction --quiet \
    && php artisan package:discover \
    && cp .env.example .env \
    && php artisan key:generate --no-interaction \
    && php /compat/_laravel/patch.php sentry \
    && touch database/database.sqlite \
    && php artisan migrate --force --no-interaction

COPY _shared/ /compat/_shared/
ENV COMPAT_LARAVEL_SDK=sentry
CMD ["sh", "/compat/_laravel/run.sh"]
