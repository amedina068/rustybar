<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventTag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventTag>
 */
class EventTagFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'project_id' => fn (array $attributes) => Event::query()->whereKey($attributes['event_id'])->value('project_id'),
            'issue_id' => fn (array $attributes) => Event::query()->whereKey($attributes['event_id'])->value('issue_id'),
            'key' => 'environment',
            'value' => 'production',
        ];
    }
}
