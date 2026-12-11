<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectKey;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A Sentry public key by default. The rollbar state makes a Rollbar access
 * token.
 *
 * @extends Factory<ProjectKey>
 */
class ProjectKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => 'Default',
            'kind' => ProjectKey::KIND_SENTRY,
            'public_key' => fn () => ProjectKey::newPublicKey(),
            'scope' => null,
            'is_active' => true,
            'rate_limit_per_minute' => null,
        ];
    }

    public function rollbar(string $scope = ProjectKey::SCOPE_POST_SERVER_ITEM): static
    {
        return $this->state(fn () => [
            'kind' => ProjectKey::KIND_ROLLBAR,
            'scope' => $scope,
        ]);
    }
}
