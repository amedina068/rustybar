<?php

namespace Database\Factories;

use App\Enums\SignalKind;
use App\Models\Issue;
use App\Models\IssueSignal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IssueSignal>
 */
class IssueSignalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'issue_id' => Issue::factory(),
            'project_id' => fn (array $attributes) => Issue::query()->whereKey($attributes['issue_id'])->value('project_id'),
            'kind' => SignalKind::NewIssue,
            'event_id' => null,
            'alert_rule_id' => null,
            'data' => null,
        ];
    }
}
