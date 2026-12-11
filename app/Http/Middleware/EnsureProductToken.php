<?php

namespace App\Http\Middleware;

use App\Support\TokenAbilities;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards `/mcp`, the product MCP server. The request must carry a Sanctum
 * token with at least one product ability. An instance-admin token opens
 * only `/mcp/admin`, so this route refuses it.
 */
class EnsureProductToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        $allowed = $token instanceof PersonalAccessToken && collect(TokenAbilities::PRODUCT)
            ->contains(fn (string $ability): bool => TokenAbilities::allows($token, $ability));

        abort_unless($allowed, 403, 'This route needs an API token with a product ability. Create one with php artisan rustybar:token:create --name=agent.');

        return $next($request);
    }
}
