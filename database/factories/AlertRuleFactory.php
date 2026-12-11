<?php

namespace Database\Factories;

use App\Enums\SignalKind;
use App\Models\AlertRule;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A new_issue rule by default. The threshold state makes a threshold rule.
 *
 * @extends Factory<AlertRule>
 */
class AlertRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => 'New issues',
            'trigger' => SignalKind::NewIssue,
            'threshold_count' => null,
            'threshold_window_minutes' => null,
            'environment' => null,
            'cooldown_minutes' => 60,
            'is_active' => true,
        ];
    }

    public function threshold(int $count, int $windowMinutes): static
    {
        return $this->state(fn () => [
            'name' => "More than {$count} events in {$windowMinutes} minutes",
            'trigger' => SignalKind::Threshold,
            'threshold_count' => $count,
            'threshold_window_minutes' => $windowMinutes,
        ]);
    }
}
