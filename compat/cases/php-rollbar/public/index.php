<?php

/**
 * A plain PHP app with rollbar/rollbar. `php -S` serves it. POST
 * /compat/checkout throws CompatCheckoutException, and the SDK sends it with
 * the request data, the person and one telemetry event.
 */

use Rollbar\Payload\Level;
use Rollbar\Rollbar;
use Rollbar\Telemetry\EventLevel;
use Rollbar\Telemetry\EventType;

require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../src/compat.php';

Rollbar::init(compat_rollbar_config((string) getenv('COMPAT_ROLLBAR_TOKEN'), (string) getenv('COMPAT_ROLLBAR_ENDPOINT')), false, false, false);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path !== '/compat/checkout') {
    echo 'ok';

    return;
}

Rollbar::captureTelemetryEvent(EventType::Log, EventLevel::Info, ['message' => 'compat breadcrumb']);

try {
    compat_checkout();
} catch (Throwable $exception) {
    Rollbar::report(Level::ERROR, $exception);
    http_response_code(500);
    echo 'captured';
}
