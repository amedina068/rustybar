<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;
use App\Policies\Concerns\ChecksOrganizationRole;

class OrganizationPolicy
{
    use ChecksOrganizationRole;

    public function view(User $user, Organization $organization): bool
    {
        return $this->isMember($user, $organization->id);
    }

    /**
     * Invite, change the role of, and remove the members.
     */
    public function manageMembers(User $user, Organization $organization): bool
    {
        return $this->hasRole($user, $organization->id, Organization::ROLE_ADMIN);
    }

    /**
     * Give or take the owner role. Only an owner can do this.
     */
    public function manageOwners(User $user, Organization $organization): bool
    {
        return $this->hasRole($user, $organization->id, Organization::ROLE_OWNER);
    }

    /**
     * Add, change and remove the notification channels.
     */
    public function manageChannels(User $user, Organization $organization): bool
    {
        return $this->hasRole($user, $organization->id, Organization::ROLE_ADMIN);
    }

    public function createProject(User $user, Organization $organization): bool
    {
        return $this->hasRole($user, $organization->id, Organization::ROLE_ADMIN);
    }
}
