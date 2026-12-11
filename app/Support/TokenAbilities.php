<?php

namespace App\Support;

use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The abilities of an API token.
 *
 * A product token opens `/mcp` and the REST API. It carries one or more of
 * the product abilities. A token with no abilities list (Sanctum stores
 * `*`, or an empty list) keeps full product access. The REST API
 * (EnsureTokenAbility) and the MCP tools both ask `allows()`.
 *
 * `instance_admin` is not a product ability. It opens only `/mcp/admin`, when
 * `MCP_ADMIN_ENABLED=true`, and no product route. Only `rustybar:token:create`
 * can make it, only for an owner, alone, and for 7 days or less. The `*` of a
 * full access token never opens the admin route, and no MCP tool can make an
 * admin token.
 */
final class TokenAbilities
{
    public const ISSUES_READ = 'issues:read';

    public const ISSUES_WRITE = 'issues:write';

    public const PROJECTS_READ = 'projects:read';

    public const PROJECTS_WRITE = 'projects:write';

    public const RELEASES_READ = 'releases:read';

    /** The product abilities, in the order that the CLI shows them. */
    public const PRODUCT = [
        self::ISSUES_READ,
        self::ISSUES_WRITE,
        self::PROJECTS_READ,
        self::PROJECTS_WRITE,
        self::RELEASES_READ,
    ];

    /** A write ability also gets its read ability, so a writer can find what it changes. */
    public const IMPLIES = [
        self::ISSUES_WRITE => self::ISSUES_READ,
        self::PROJECTS_WRITE => self::PROJECTS_READ,
    ];

    public const INSTANCE_ADMIN = 'instance_admin';

    public const ADMIN_MAX_DAYS = 7;

    public const ADMIN_DEFAULT_DAYS = 1;

    /**
     * True when the token can use the product ability. A `*` token can use
     * every product ability. An admin token can use none.
     */
    public static function allows(?HasAbilities $token, string $ability): bool
    {
        if ($token === null || ! in_array($ability, self::PRODUCT, true)) {
            return false;
        }

        // A session login has a transient token that can do everything the
        // user can do. Only a stored token has an ability list.
        if (! $token instanceof PersonalAccessToken) {
            return $token->can($ability);
        }

        // A stored token with an empty list is the same as `*`: a token from
        // before the abilities. A token that is not stored (Sanctum::actingAs
        // in a test) has no list, so it answers through can().
        if ($token->exists && self::of($token) === []) {
            return true;
        }

        return $token->can($ability);
    }

    /**
     * True only when the ability list names `instance_admin`. A `*` token is
     * not an admin token.
     */
    public static function isInstanceAdmin(?HasAbilities $token): bool
    {
        return $token !== null && in_array(self::INSTANCE_ADMIN, self::of($token), true);
    }

    /**
     * Adds the implied read abilities and sorts the list in the order of
     * PRODUCT.
     *
     * @param  list<string>  $abilities
     * @return list<string>
     */
    public static function normalize(array $abilities): array
    {
        foreach ($abilities as $ability) {
            if (isset(self::IMPLIES[$ability])) {
                $abilities[] = self::IMPLIES[$ability];
            }
        }

        return array_values(array_filter(self::PRODUCT, fn (string $ability): bool => in_array($ability, $abilities, true)));
    }

    /**
     * @return list<string>
     */
    private static function of(HasAbilities $token): array
    {
        return $token instanceof PersonalAccessToken ? array_values((array) $token->abilities) : [];
    }
}
