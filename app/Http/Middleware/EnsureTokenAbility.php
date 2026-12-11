<?php

namespace App\Http\Middleware;

use App\Support\TokenAbilities;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks one ability of the API token, for example `issues:read`.
 *
 * A token with no abilities list (an empty list, or `*`) keeps full access,
 * so the tokens that existed before the abilities still work.
 */
class EnsureTokenAbility
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $token = $request->user()?->currentAccessToken();

        // A session (TransientToken) has every ability.
        if (! $token instanceof HasAbilities || $token instanceof TransientToken) {
            return $next($request);
        }

        // TokenAbilities is the one rule for the REST API and the MCP tools.
        if (TokenAbilities::allows($token, $ability)) {
            return $next($request);
        }

        return response()->json([
            'message' => "This token does not have the {$ability} ability.",
        ], 403);
    }
}
