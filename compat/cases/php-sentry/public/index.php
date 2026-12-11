<?php

use Sentry\State\IsolationScope;

/**
 * A plain PHP app with sentry/sentry. `php -S` serves it. POST
 * /compat/checkout throws CompatCheckoutException, and the SDK sends it with
 * the request data, the user, a tag, and a breadcrumb.
 */

require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../src/compat.php';

\Sentry\init(compat_sentry_options((string) getenv('COMPAT_SENTRY_DSN')));

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path !== '/compat/checkout') {
    echo 'ok';

    return;
}

\Sentry\configureIsolationScope(function (IsolationScope $scope): void {
    $scope->setUser(['id' => 'compat-user-1', 'email' => 'buyer@example.com']);
    $scope->setTag('compat_case', 'php-sentry');
});
\Sentry\addBreadcrumb('compat', 'compat breadcrumb');

try {
    compat_checkout();
} catch (Throwable $exception) {
    \Sentry\captureException($exception);
    \Sentry\flush();
    http_response_code(500);
    echo 'captured';
}
