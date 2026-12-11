<?php

namespace Database\Factories;

use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Issue>
 */
class IssueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'fingerprint' => fn () => hash('sha256', (string) Str::uuid()),
            'grouping_version' => 1,
            'title' => 'RuntimeException: Invoice 1042 has no customer email.',
            'culprit' => 'App\\Services\\InvoiceMailer::send',
            'level' => Level::Error,
            'platform' => 'php',
            'status' => IssueStatus::Unresolved,
            'is_regression' => false,
            'first_seen' => now()->subHour(),
            'last_seen' => now(),
            'times_seen' => 1,
            'users_seen' => 0,
            'first_release' => '2026.12.1',
            'last_release' => '2026.12.1',
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn () => [
            'status' => IssueStatus::Resolved,
            'resolved_at' => now(),
        ]);
    }

    public function muted(): static
    {
        return $this->state(fn () => [
            'status' => IssueStatus::Muted,
        ]);
    }
}
