<?php

namespace App\Alerts;

use Closure;
use Illuminate\Validation\ValidationException;

/**
 * The checks of the URL of a Slack, Discord or generic webhook channel.
 *
 * A Slack URL starts with https://hooks.slack.com/. A Discord URL starts
 * with https://discord.com/api/webhooks/. A generic webhook can use any
 * http or https URL, but not a loopback or link-local address (for example
 * the metadata service of a cloud server). Private networks are allowed,
 * because a self-hosted instance often sends to an internal service.
 */
final class WebhookUrl
{
    private const PREFIXES = [
        'slack' => ['https://hooks.slack.com/'],
        'discord' => ['https://discord.com/api/webhooks/', 'https://discordapp.com/api/webhooks/', 'https://ptb.discord.com/api/webhooks/', 'https://canary.discord.com/api/webhooks/'],
    ];

    /**
     * @var (Closure(string): (string|false))|null
     */
    private static ?Closure $resolver = null;

    /**
     * Tests use a fixed resolver, so they do no DNS lookup.
     *
     * @param  (Closure(string): (string|false))|null  $resolver
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * @throws ValidationException
     */
    public static function check(string $type, string $url, string $field = 'url'): void
    {
        $error = self::error($type, $url);

        if ($error !== null) {
            throw ValidationException::withMessages([$field => $error]);
        }
    }

    public static function error(string $type, string $url): ?string
    {
        if (isset(self::PREFIXES[$type])) {
            foreach (self::PREFIXES[$type] as $prefix) {
                if (str_starts_with($url, $prefix)) {
                    return null;
                }
            }

            return 'The URL must start with '.self::PREFIXES[$type][0].'.';
        }

        $parts = parse_url($url);
        $scheme = $parts['scheme'] ?? null;
        $host = trim((string) ($parts['host'] ?? ''), '[]');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return 'The URL must start with http:// or https://.';
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : self::resolve($host);

        if ($ip !== false && self::isBlocked($ip)) {
            return 'The URL must not point to a loopback or link-local address.';
        }

        return null;
    }

    private static function resolve(string $host): string|false
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }

        $ip = gethostbyname($host);

        return $ip === $host ? false : $ip;
    }

    private static function isBlocked(string $ip): bool
    {
        if (str_starts_with(strtolower($ip), '::ffff:')) {
            $ip = substr($ip, 7);
        }

        if ($ip === '::1' || $ip === '0.0.0.0' || str_starts_with(strtolower($ip), 'fe80:')) {
            return true;
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }

        $long = ip2long($ip);

        foreach (['127.0.0.0/8', '169.254.0.0/16', '0.0.0.0/8'] as $cidr) {
            [$network, $bits] = explode('/', $cidr);
            $mask = -1 << (32 - (int) $bits);

            if (($long & $mask) === (ip2long($network) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
