<?php

namespace Database\Factories;

use App\Models\Issue;
use App\Models\IssueHourlyCount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IssueHourlyCount>
 */
class IssueHourlyCountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'issue_id' => Issue::factory(),
            'project_id' => fn (array $attributes) => Issue::query()->whereKey($attributes['issue_id'])->value('project_id'),
            'hour' => now()->startOfHour(),
            'count' => 1,
        ];
    }
}
