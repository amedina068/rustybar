# The php-sentry case: plain PHP with sentry/sentry. The build context is
# compat/cases. COMPAT_LATEST=1 installs the latest SDK version.
FROM php:8.4.27-cli-trixie

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY php-sentry/composer.json php-sentry/composer.lock ./
ARG COMPAT_LATEST=0
RUN if [ "$COMPAT_LATEST" = "1" ]; then \
        composer require --no-interaction --no-progress --no-update sentry/sentry:'*' \
        && composer update --no-interaction --no-progress; \
    else \
        composer install --no-interaction --no-progress; \
    fi

COPY _shared/ /compat/_shared/
COPY php-sentry/public/ ./public/
COPY php-sentry/src/ ./src/
COPY php-sentry/bin/ ./bin/
COPY php-sentry/run.sh ./run.sh

CMD ["sh", "/app/run.sh"]
