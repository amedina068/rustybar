<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrganizationInvitation>
 */
class OrganizationInvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'email' => fake()->unique()->safeEmail(),
            'role' => Organization::ROLE_MEMBER,
            'token_hash' => OrganizationInvitation::hashToken(OrganizationInvitation::newToken()),
            'invited_by_user_id' => null,
            'expires_at' => now()->addDays(OrganizationInvitation::LIFETIME_DAYS),
        ];
    }

    /**
     * Uses a known token, so a test can open the link.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn () => ['token_hash' => OrganizationInvitation::hashToken($token)]);
    }
}
