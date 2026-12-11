<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustHosts as Middleware;
use Illuminate\Http\Request;

/**
 * The app answers only for the host of APP_URL, the loopback names (the
 * health checks use them) and the hosts in TRUSTED_HOSTS. A request with
 * another Host header gets 400.
 *
 * The middleware runs after TrustProxies, so the check also covers the
 * X-Forwarded-Host header of a trusted proxy. It reads the host at once:
 * Symfony checks the host only when a caller reads it.
 */
class TrustHosts extends Middleware
{
    private const LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * @return array<int, string>
     */
    public function hosts(): array
    {
        $hosts = [
            parse_url((string) $this->app['config']->get('app.url'), PHP_URL_HOST),
            ...self::LOOPBACK,
            ...(array) $this->app['config']->get('rustybar.trusted_hosts', []),
        ];

        return array_values(array_unique(array_map(
            fn (string $host): string => '^'.preg_quote(strtolower($host)).'$',
            array_filter($hosts, fn (mixed $host): bool => is_string($host) && $host !== ''),
        )));
    }

    /**
     * @param  Closure(Request): mixed  $next
     */
    public function handle(Request $request, $next): mixed
    {
        return parent::handle($request, function (Request $request) use ($next): mixed {
            if ($this->shouldSpecifyTrustedHosts()) {
                $request->getHost();
            }

            return $next($request);
        });
    }

    protected function shouldSpecifyTrustedHosts(): bool
    {
        return ! $this->app->environment('local');
    }
}
