<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\User;

/**
 * The organization that the dashboard shows for a user. v0.1 has one
 * organization for each user in practice, so it is the first organization
 * that the user joined.
 */
final class CurrentOrganization
{
    public static function for(?User $user): ?Organization
    {
        if ($user === null) {
            return null;
        }

        return $user->organizations()->orderBy('organization_user.id')->first();
    }

    /**
     * Like for(), but answers 404 when the user has no organization.
     */
    public static function orFail(?User $user): Organization
    {
        $organization = self::for($user);

        abort_if($organization === null, 404);

        return $organization;
    }
}
