<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\PersonalAccessToken;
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

        $abilities = $token instanceof PersonalAccessToken ? $token->getAttribute('abilities') : null;
        $noList = $abilities === [] || ($abilities === null && $token instanceof PersonalAccessToken && $token->exists);

        if ($noList || $token->can($ability)) {
            return $next($request);
        }

        return response()->json([
            'message' => "This token does not have the {$ability} ability.",
        ], 403);
    }
}
