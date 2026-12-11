<?php

namespace App\Compat;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Writes each error of the SDK to stderr. A warning of the SDK is not a
 * transport error, so the logger skips it. The orchestrator reads the lines
 * that start with SDK-ERROR. COMPAT_SDK_PREFIX changes the prefix for the
 * rate-limit burst, where a 429 is the expected result.
 */
final class CompatSdkLogger extends AbstractLogger
{
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if (! in_array($level, [LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY], true)) {
            return;
        }
        $prefix = getenv('COMPAT_SDK_PREFIX') ?: 'SDK-ERROR';
        file_put_contents('php://stderr', "{$prefix}: [{$level}] ".substr((string) $message, 0, 400)."\n");
    }
}
