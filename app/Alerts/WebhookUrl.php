<?php

namespace App\Alerts;

use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * The checks of the URL of a Slack, Discord or generic webhook channel.
 *
 * A Slack URL starts with https://hooks.slack.com/. A Discord URL starts
 * with https://discord.com/api/webhooks/. A generic webhook can use any
 * http or https URL.
 *
 * Each URL must resolve only to public addresses. The check reads the A and
 * the AAAA records. One blocked record blocks the host. Loopback, link-local,
 * multicast, "this network" and the metadata addresses are always blocked.
 * The private networks (RFC 1918, CGNAT and IPv6 ULA) are blocked unless
 * RUSTYBAR_ALLOW_PRIVATE_WEBHOOKS is true.
 *
 * The senders connect through `client()`. It checks the URL again and pins
 * the connection to the checked addresses with CURLOPT_RESOLVE. Then a DNS
 * answer that changes between the check and the connection has no effect.
 */
final class WebhookUrl
{
    private const PREFIXES = [
        'slack' => ['https://hooks.slack.com/'],
        'discord' => ['https://discord.com/api/webhooks/', 'https://discordapp.com/api/webhooks/', 'https://ptb.discord.com/api/webhooks/', 'https://canary.discord.com/api/webhooks/'],
    ];

    /**
     * Blocked also with the private opt-in.
     */
    private const ALWAYS_BLOCKED = [
        '0.0.0.0/8',          // "this network"
        '127.0.0.0/8',        // loopback
        '169.254.0.0/16',     // link-local, with the metadata service 169.254.169.254
        '100.100.100.200/32', // the metadata service of Alibaba Cloud
        '192.0.0.0/24',       // IETF protocol assignments, with the Oracle metadata service 192.0.0.192
        '224.0.0.0/4',        // multicast
        '240.0.0.0/4',        // reserved, with the broadcast address
        '::/128',             // unspecified
        '::1/128',            // loopback
        'fe80::/10',          // link-local
        'fec0::/10',          // site-local (deprecated)
        'ff00::/8',           // multicast
        'fd00:ec2::254/128',  // the IPv6 metadata service of AWS
    ];

    /**
     * Blocked unless RUSTYBAR_ALLOW_PRIVATE_WEBHOOKS is true.
     */
    private const PRIVATE = [
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '100.64.0.0/10', // CGNAT
        'fc00::/7',      // unique local addresses
    ];

    /**
     * IPv6 ranges that hold an IPv4 address, and the byte offset of that
     * address. The check applies the IPv4 rules to it.
     */
    private const EMBEDDED_IPV4 = [
        '::ffff:0:0/96' => 12, // IPv4-mapped
        '::/96' => 12,         // IPv4-compatible (deprecated)
        '64:ff9b::/96' => 12,  // NAT64
        '2002::/16' => 2,      // 6to4
    ];

    /**
     * @var (Closure(string): (list<string>|string|false))|null
     */
    private static ?Closure $resolver = null;

    /**
     * Tests use a fixed resolver, so they do no DNS lookup. The resolver
     * returns the addresses of the host.
     *
     * @param  (Closure(string): (list<string>|string|false))|null  $resolver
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
        return self::inspect($type, $url)['error'];
    }

    /**
     * An HTTP client for the URL: a 10 second timeout, no redirects, and the
     * connection pinned to the addresses that passed the check.
     *
     * @throws WebhookUrlRefused when the URL does not pass the check
     */
    public static function client(string $type, string $url): PendingRequest
    {
        $result = self::inspect($type, $url);

        if ($result['error'] !== null) {
            throw new WebhookUrlRefused($result['error']);
        }

        $request = Http::timeout(10)->withoutRedirecting();

        return $result['pin'] === null
            ? $request
            : $request->withOptions(['curl' => [CURLOPT_RESOLVE => [$result['pin']]]]);
    }

    public static function isBlocked(string $ip): bool
    {
        $binary = @inet_pton($ip);

        if ($binary === false) {
            return true;
        }

        // :: and ::1 are in ::/96, but they are not IPv4 addresses.
        if (strlen($binary) === 16 && ! in_array($binary, [inet_pton('::'), inet_pton('::1')], true)) {
            foreach (self::EMBEDDED_IPV4 as $cidr => $offset) {
                if (self::inRange($binary, $cidr)) {
                    return self::isBlocked((string) inet_ntop(substr($binary, $offset, 4)));
                }
            }
        }

        foreach (self::ALWAYS_BLOCKED as $cidr) {
            if (self::inRange($binary, $cidr)) {
                return true;
            }
        }

        if (config('rustybar.webhooks.allow_private')) {
            return false;
        }

        foreach (self::PRIVATE as $cidr) {
            if (self::inRange($binary, $cidr)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{error: string|null, pin: string|null}
     */
    private static function inspect(string $type, string $url): array
    {
        if (isset(self::PREFIXES[$type]) && ! self::hasPrefix($type, $url)) {
            return ['error' => 'The URL must start with '.self::PREFIXES[$type][0].'.', 'pin' => null];
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return ['error' => 'The URL must start with http:// or https://.', 'pin' => null];
        }

        $literal = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $ips = $literal ? [$host] : self::resolve($host);

        if ($ips === []) {
            return ['error' => "The host {$host} has no A or AAAA record.", 'pin' => null];
        }

        foreach ($ips as $ip) {
            if (self::isBlocked($ip)) {
                return ['error' => self::blockedMessage(), 'pin' => null];
            }
        }

        if ($literal) {
            return ['error' => null, 'pin' => null];
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        // IPv4 first, so a server with no IPv6 route can connect.
        usort($ips, fn (string $a, string $b): int => (int) str_contains($a, ':') <=> (int) str_contains($b, ':'));
        $addresses = array_map(fn (string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip, $ips);

        return ['error' => null, 'pin' => "{$host}:{$port}:".implode(',', $addresses)];
    }

    private static function hasPrefix(string $type, string $url): bool
    {
        foreach (self::PREFIXES[$type] as $prefix) {
            if (str_starts_with($url, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private static function blockedMessage(): string
    {
        return config('rustybar.webhooks.allow_private')
            ? 'The URL must not point to a loopback, link-local, multicast or metadata address.'
            : 'The URL must not point to a private, loopback, link-local, multicast or metadata address. To send to a private network, set RUSTYBAR_ALLOW_PRIVATE_WEBHOOKS=true.';
    }

    /**
     * The A and AAAA addresses of the host, with no duplicates.
     *
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            $answer = (self::$resolver)($host);
        } else {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            $answer = [];

            foreach (is_array($records) ? $records : [] as $record) {
                $answer[] = $record['ip'] ?? $record['ipv6'] ?? null;
            }
        }

        $answer = is_array($answer) ? $answer : ($answer === false ? [] : [$answer]);

        return array_values(array_unique(array_filter(
            $answer,
            fn (mixed $ip): bool => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false,
        )));
    }

    private static function inRange(string $binary, string $cidr): bool
    {
        [$network, $bits] = explode('/', $cidr);
        $network = (string) inet_pton($network);

        if (strlen($network) !== strlen($binary)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);

        if (strncmp($binary, $network, $bytes) !== 0) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($binary[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
    }
}
