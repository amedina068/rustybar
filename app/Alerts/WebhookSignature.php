<?php

namespace App\Alerts;

/**
 * The signature of a generic webhook. It is the BYOMailer pattern:
 *
 *   X-Rustybar-Signature: sha256=<hex HMAC-SHA256 of "<timestamp>.<raw body>">
 *
 * The key is the secret of the channel. The receiver computes the same
 * value, compares it in constant time, and checks that X-Rustybar-Timestamp
 * is recent.
 */
final class WebhookSignature
{
    public const HEADER = 'X-Rustybar-Signature';

    public static function sign(string $timestamp, string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function verify(string $signature, string $timestamp, string $body, string $secret): bool
    {
        return hash_equals(self::sign($timestamp, $body, $secret), $signature);
    }
}
