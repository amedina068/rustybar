<?php

namespace Tests\Concerns;

use App\Actions\Projects\CreateProject;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;

/**
 * Makes the owner of an instance, with an organization and a project, the
 * same as `rustybar:install` makes them.
 */
trait CreatesOwner
{
    protected function createOwner(string $email = 'owner@example.com', string $organization = 'Acme', string $project = 'Shop'): User
    {
        $owner = User::factory()->create(['name' => 'Olive Owner', 'email' => $email]);
        $owner->forceFill(['is_owner' => true])->save();

        $org = Organization::query()->create(['name' => $organization, 'slug' => Organization::uniqueSlug($organization)]);
        $org->users()->attach($owner->id, ['role' => Organization::ROLE_OWNER]);

        app(CreateProject::class)->handle($org, $project);

        return $owner;
    }

    protected function firstProject(): Project
    {
        return Project::query()->orderBy('id')->firstOrFail();
    }
}
