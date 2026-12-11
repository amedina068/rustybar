<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Each URL that a request generates uses APP_URL, never the Host header or
 * the X-Forwarded-* headers. Then a forged Host cannot change the links in
 * the emails: the password reset, the invitations and the login links.
 *
 * A console command already uses APP_URL. This is a middleware and not a
 * provider setting, so `wayfinder:generate` keeps relative URLs.
 */
class UseAppUrl
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $root = rtrim((string) config('app.url'), '/');

        if ($root !== '') {
            URL::forceRootUrl($root);
            URL::forceScheme((string) (parse_url($root, PHP_URL_SCHEME) ?: 'http'));
        }

        return $next($request);
    }
}
