<?php

namespace App\Http\Middleware;

use App\Support\InstanceSetup;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the entry pages of a new instance to the setup page.
 *
 * The middleware reads the database only for GET / and GET /login. Every
 * other request passes with no query. rustybar has no public sign-up, so
 * routes/web.php sends /register to setup or answers 404.
 */
class RedirectToSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        $entryPage = $request->isMethod('GET') && $request->is('/', 'login');

        if ($entryPage && InstanceSetup::isNeeded()) {
            return redirect('/setup');
        }

        return $next($request);
    }
}
