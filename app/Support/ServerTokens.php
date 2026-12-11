<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectKey;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Contracts\HasAbilities;

/**
 * Who sees the Rollbar post_server_item token of a project.
 *
 * The token can write any event to the project, so only an owner or an admin
 * of the organization sees it. An API token also needs projects:write. The
 * other members see a masked value. The DSN and a post_client_item token are
 * public by design, so each member sees them.
 */
final class ServerTokens
{
    private const VISIBLE_CHARACTERS = 4;

    public static function visibleTo(?User $user, Project $project): bool
    {
        if ($user === null || ! Gate::forUser($user)->allows('manageKeys', $project)) {
            return false;
        }

        /** @var HasAbilities|null $token A session login has no token. */
        $token = $user->currentAccessToken();

        // A session login has no stored token and gets the rights of the user.
        return $token === null || TokenAbilities::allows($token, TokenAbilities::PROJECTS_WRITE);
    }

    /**
     * `Project::connectionDetails()` for this user. The server token is
     * masked when the user cannot see it. `access_token_masked` says which.
     *
     * @return array{id: int, name: string, slug: string, dsn: string|null, rollbar: array{endpoint: string, item_url: string, access_token: string|null, access_token_masked: bool}}
     */
    public static function connection(Project $project, ?User $user): array
    {
        $connection = $project->connectionDetails();
        $visible = self::visibleTo($user, $project);

        if (! $visible) {
            $connection['rollbar']['access_token'] = self::mask($connection['rollbar']['access_token']);
        }

        $connection['rollbar']['access_token_masked'] = ! $visible && $connection['rollbar']['access_token'] !== null;

        return $connection;
    }

    /**
     * True when the key is a server token that the user cannot see.
     */
    public static function hides(ProjectKey $key, bool $visible): bool
    {
        return ! $visible && $key->kind === ProjectKey::KIND_ROLLBAR && $key->scope === ProjectKey::SCOPE_POST_SERVER_ITEM;
    }

    public static function mask(?string $token): ?string
    {
        if ($token === null) {
            return null;
        }

        return substr($token, 0, self::VISIBLE_CHARACTERS).str_repeat('•', max(0, strlen($token) - self::VISIBLE_CHARACTERS));
    }
}
