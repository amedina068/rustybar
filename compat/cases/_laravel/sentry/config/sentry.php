<?php

use App\Compat\CompatSdkLogger;

/*
 * The default config of sentry/sentry-laravel, plus a logger that shows the
 * errors of the SDK. The environment variables of run.sh set the DSN, the
 * release, the environment and send_default_pii.
 */
return array_merge(require base_path('vendor/sentry/sentry-laravel/config/sentry.php'), [
    'logger' => CompatSdkLogger::class,
]);
