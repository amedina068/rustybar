<?php

namespace App\Compat;

use Rollbar\Rollbar;
use Rollbar\Telemetry\EventLevel;
use Rollbar\Telemetry\EventType;
use Sentry\Breadcrumb;
use Sentry\State\Scope;

/**
 * Adds the user, a tag and a breadcrumb with the API of the SDK that the app
 * has: sentry/sentry-laravel or rollbar/rollbar-laravel.
 */
final class Sdk
{
    public static function prepare(): void
    {
        if (function_exists('Sentry\configureScope')) {
            \Sentry\configureScope(function (Scope $scope): void {
                $scope->setUser(['id' => 'compat-user-1', 'email' => 'buyer@example.com']);
                $scope->setTag('compat_case', (string) env('COMPAT_CASE', 'laravel'));
            });
            \Sentry\addBreadcrumb(new Breadcrumb(
                Breadcrumb::LEVEL_INFO,
                Breadcrumb::TYPE_DEFAULT,
                'compat',
                'compat breadcrumb',
            ));
        }

        if (class_exists(Rollbar::class) && Rollbar::logger() !== null) {
            Rollbar::captureTelemetryEvent(EventType::Log, EventLevel::Info, ['message' => 'compat breadcrumb']);
        }
    }

    public static function flush(): void
    {
        if (function_exists('Sentry\flush')) {
            \Sentry\flush();
        }
    }
}
