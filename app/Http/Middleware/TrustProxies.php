<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * The image runs Caddy on 127.0.0.1 in front of NGINX. The app trusts the
 * X-Forwarded-* headers from that address, so `$request->ip()` is the
 * client, not the proxy. A proxy on the host or in another container needs
 * its address in TRUSTED_PROXIES (a comma-separated list of IPs or CIDRs).
 */
class TrustProxies extends Middleware
{
    public const LOOPBACK = ['127.0.0.1', '::1'];

    /**
     * @return array<int, string>|string
     */
    protected function proxies(): array|string
    {
        $extra = (array) config('rustybar.trusted_proxies', []);

        return in_array('*', $extra, true) ? '*' : [...self::LOOPBACK, ...$extra];
    }
}
