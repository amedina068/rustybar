<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Policies\Concerns\ChecksOrganizationRole;

/**
 * Each member of the organization can read a project and work on its
 * issues. An admin or an owner changes the settings, the keys and the alert
 * rules.
 */
class ProjectPolicy
{
    use ChecksOrganizationRole;

    public function view(User $user, Project $project): bool
    {
        return $this->isMember($user, $project->organization_id);
    }

    public function update(User $user, Project $project): bool
    {
        return $this->hasRole($user, $project->organization_id, Organization::ROLE_ADMIN);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->hasRole($user, $project->organization_id, Organization::ROLE_ADMIN);
    }

    public function manageKeys(User $user, Project $project): bool
    {
        return $this->hasRole($user, $project->organization_id, Organization::ROLE_ADMIN);
    }

    public function manageAlerts(User $user, Project $project): bool
    {
        return $this->hasRole($user, $project->organization_id, Organization::ROLE_ADMIN);
    }
}
