<?php

namespace Database\Factories;

use App\Models\NotificationChannel;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationChannel>
 */
class NotificationChannelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'type' => NotificationChannel::TYPE_EMAIL,
            'name' => 'Team email',
            'config' => ['address' => fake()->safeEmail()],
            'is_active' => true,
        ];
    }
}
