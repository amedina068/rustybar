# The php-rollbar case: plain PHP with rollbar/rollbar. The build context is
# compat/cases. COMPAT_LATEST=1 installs the latest SDK version.
FROM php:8.4.27-cli-trixie

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY php-rollbar/composer.json php-rollbar/composer.lock ./
ARG COMPAT_LATEST=0
RUN if [ "$COMPAT_LATEST" = "1" ]; then \
        composer require --no-interaction --no-progress --no-update rollbar/rollbar:'*' \
        && composer update --no-interaction --no-progress; \
    else \
        composer install --no-interaction --no-progress; \
    fi

COPY _shared/ /compat/_shared/
COPY php-rollbar/public/ ./public/
COPY php-rollbar/src/ ./src/
COPY php-rollbar/bin/ ./bin/
COPY php-rollbar/run.sh ./run.sh

CMD ["sh", "/app/run.sh"]
