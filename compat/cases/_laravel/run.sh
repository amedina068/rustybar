#!/bin/sh
# The Laravel cases. COMPAT_LARAVEL_SDK is sentry or rollbar.
#
# sentry:  the HTTP, queue, command and schedule scenarios, then the burst.
# rollbar: the HTTP scenario, then the burst.
#
# `php -S` serves the app, not `php artisan serve`, because artisan serve
# removes the environment variables of the container from the server process.
set -u
cd /app
sdk="${COMPAT_LARAVEL_SDK:-sentry}"

php -r 'require "vendor/autoload.php"; foreach (["laravel/framework", "sentry/sentry-laravel", "sentry/sentry", "rollbar/rollbar-laravel", "rollbar/rollbar"] as $p) { if (\Composer\InstalledVersions::isInstalled($p)) { echo "COMPAT-VERSION: $p ", \Composer\InstalledVersions::getPrettyVersion($p), "\n"; } }'

if [ "$sdk" = "sentry" ]; then
    export SENTRY_LARAVEL_DSN="$COMPAT_SENTRY_DSN"
    export SENTRY_RELEASE="$COMPAT_RELEASE"
    export SENTRY_ENVIRONMENT="$COMPAT_ENVIRONMENT"
    export SENTRY_SEND_DEFAULT_PII=true
else
    export ROLLBAR_TOKEN="$COMPAT_ROLLBAR_TOKEN"
    export ROLLBAR_ENDPOINT="$COMPAT_ROLLBAR_ENDPOINT"
    export LOG_STACK=stderr,rollbar
fi

# server.php of Laravel reads the public folder from the working folder.
(cd public && exec php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) 2>&1 &
server=$!
/compat/_shared/wait-http.sh http://127.0.0.1:8000/up || exit 1

echo "== HTTP scenario"
/compat/_shared/send-checkout.sh http://127.0.0.1:8000/compat/checkout 10

if [ "$sdk" = "sentry" ]; then
    echo "== queue scenario"
    php artisan compat:dispatch
    php artisan queue:work --once --tries=1 --stop-when-empty
    echo "== command scenario"
    php artisan compat:fail || true
    echo "== schedule scenario"
    php artisan schedule:run
fi

echo "== rate-limit burst"
if [ "$sdk" = "sentry" ]; then
    SENTRY_LARAVEL_DSN="${COMPAT_LIMITED_SENTRY_DSN:-}" COMPAT_SDK_PREFIX=SDK-LOG php artisan compat:burst
else
    ROLLBAR_TOKEN="${COMPAT_LIMITED_ROLLBAR_TOKEN:-}" ROLLBAR_ENDPOINT="${COMPAT_LIMITED_ROLLBAR_ENDPOINT:-}" \
        COMPAT_SDK_PREFIX=SDK-LOG php artisan compat:burst
fi

kill "$server" 2>/dev/null
wait "$server" 2>/dev/null
exit 0
