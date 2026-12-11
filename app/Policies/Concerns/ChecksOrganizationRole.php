<?php

namespace App\Policies\Concerns;

use App\Models\Organization;
use App\Models\User;

/**
 * The role checks of the policies. An owner can do all that an admin can do,
 * and an admin can do all that a member can do.
 */
trait ChecksOrganizationRole
{
    private const RANKS = [
        Organization::ROLE_MEMBER => 1,
        Organization::ROLE_ADMIN => 2,
        Organization::ROLE_OWNER => 3,
    ];

    protected function isMember(User $user, int $organizationId): bool
    {
        return $user->roleIn($organizationId) !== null;
    }

    protected function hasRole(User $user, int $organizationId, string $minimum): bool
    {
        $role = $user->roleIn($organizationId);

        return $role !== null && (self::RANKS[$role] ?? 0) >= self::RANKS[$minimum];
    }
}
