<?php

namespace Tests\Concerns;

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;

/**
 * An organization with one project and a user of the given role.
 */
trait CreatesWorkspace
{
    /**
     * @return array{0: User, 1: Project, 2: Organization}
     */
    protected function workspace(string $role = Organization::ROLE_OWNER): array
    {
        $organization = Organization::factory()->create(['name' => 'Acme']);
        $user = User::factory()->create();
        $organization->users()->attach($user, ['role' => $role]);
        $project = Project::factory()->for($organization)->create(['name' => 'Checkout']);

        return [$user, $project, $organization];
    }

    protected function memberOf(Organization $organization, string $role = Organization::ROLE_MEMBER): User
    {
        $user = User::factory()->create();
        $organization->users()->attach($user, ['role' => $role]);

        return $user;
    }
}
