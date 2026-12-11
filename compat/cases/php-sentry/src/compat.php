<?php

/**
 * The shared code of the php-sentry case: the exception, the function that
 * throws it, and a logger that shows the errors of the SDK.
 */

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

final class CompatCheckoutException extends RuntimeException {}

final class CompatBurstException extends RuntimeException {}

function compat_checkout(): void
{
    throw new CompatCheckoutException('compat php checkout failed');
}

/**
 * Writes each error of the SDK to stderr. A warning of the SDK is not a
 * transport error, so the logger skips it. The orchestrator reads the lines
 * that start with SDK-ERROR.
 */
final class CompatSdkLogger extends AbstractLogger
{
    public function __construct(private readonly string $prefix = 'SDK-ERROR') {}

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (! in_array($level, [LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY], true)) {
            return;
        }
        file_put_contents('php://stderr', "{$this->prefix}: [{$level}] {$message}\n");
    }
}

function compat_sentry_options(string $dsn, string $prefix = 'SDK-ERROR'): array
{
    return [
        'dsn' => $dsn,
        'environment' => getenv('COMPAT_ENVIRONMENT') ?: 'compat',
        'release' => getenv('COMPAT_RELEASE') ?: 'php-sentry@1.0.0',
        'in_app_exclude' => [dirname(__DIR__).'/vendor'],
        'logger' => new CompatSdkLogger($prefix),
    ];
}
