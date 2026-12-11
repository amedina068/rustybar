<?php

namespace App\Actions\Projects;

use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectKey;

/**
 * Creates a project with a Sentry key and a Rollbar server token, so an SDK
 * can send events at once.
 */
class CreateProject
{
    public function handle(Organization $organization, string $name, ?string $platform = null): Project
    {
        $project = $organization->projects()->create([
            'name' => $name,
            'slug' => Project::uniqueSlug($organization->id, $name),
            'platform' => $platform,
        ]);

        $project->keys()->create([
            'name' => 'Default',
            'kind' => ProjectKey::KIND_SENTRY,
            'public_key' => ProjectKey::newPublicKey(),
        ]);

        $project->keys()->create([
            'name' => 'Default server token',
            'kind' => ProjectKey::KIND_ROLLBAR,
            'public_key' => ProjectKey::newPublicKey(),
            'scope' => ProjectKey::SCOPE_POST_SERVER_ITEM,
        ]);

        return $project;
    }
}
