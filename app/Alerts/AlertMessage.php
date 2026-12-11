<?php

namespace App\Alerts;

use App\Enums\SignalKind;
use App\Models\Issue;
use App\Models\IssueSignal;
use App\Models\NotificationChannel;
use App\Models\Project;
use App\Support\IssueDetail;
use Illuminate\Support\Str;

/**
 * The content of one alert. The senders turn it into an email, a Slack or
 * Discord message, or a signed webhook body. It is an array of scalars, so
 * a queued job can carry it.
 */
final class AlertMessage
{
    public const KIND_TEST = 'test';

    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(public readonly array $data) {}

    /**
     * @param  array{environment?: string|null, release?: string|null}  $event
     */
    public static function fromSignal(IssueSignal $signal, Issue $issue, Project $project, array $event, ?string $ruleName): self
    {
        return new self([
            'type' => self::type($signal->kind->value),
            'delivery_id' => (string) Str::uuid(),
            'created_at' => IssueDetail::time(now()),
            'project' => ['id' => $project->id, 'name' => $project->name],
            'issue' => [
                'id' => $issue->id,
                'title' => $issue->title,
                'culprit' => $issue->culprit,
                'level' => $issue->level->value,
                'status' => $issue->status->value,
                'times_seen' => $issue->times_seen,
                'first_seen' => IssueDetail::time($issue->first_seen),
                'last_seen' => IssueDetail::time($issue->last_seen),
                'url' => route('projects.issues.show', [$project->id, $issue->id]),
            ],
            'event' => [
                'event_id' => $signal->event_id,
                'environment' => $event['environment'] ?? null,
                'release' => $event['release'] ?? null,
            ],
            'rule' => $ruleName === null ? null : ['name' => $ruleName],
            'data' => $signal->data,
        ]);
    }

    /**
     * The message of the "Send a test notification" button.
     */
    public static function test(NotificationChannel $channel): self
    {
        return new self([
            'type' => self::KIND_TEST,
            'delivery_id' => (string) Str::uuid(),
            'created_at' => IssueDetail::time(now()),
            'project' => null,
            'issue' => null,
            'event' => null,
            'rule' => null,
            'data' => ['channel' => $channel->name],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * The value of the X-Rustybar-Event header and of `type` in the body.
     */
    public static function type(string $signalKind): string
    {
        return match ($signalKind) {
            SignalKind::NewIssue->value => 'issue.new',
            SignalKind::Regression->value => 'issue.regression',
            SignalKind::Threshold->value => 'issue.threshold',
            default => $signalKind,
        };
    }

    public function isTest(): bool
    {
        return $this->data['type'] === self::KIND_TEST;
    }

    /**
     * One line for a chat message or an email subject.
     */
    public function headline(): string
    {
        if ($this->isTest()) {
            return 'Test notification from rustybar';
        }

        $project = $this->data['project']['name'];

        return match ($this->data['type']) {
            'issue.new' => "New issue in {$project}",
            'issue.regression' => "Regression in {$project}",
            'issue.threshold' => sprintf('%s events in %s minutes in %s', $this->data['data']['count'] ?? '?', $this->data['data']['window_minutes'] ?? '?', $project),
            default => "Alert in {$project}",
        };
    }

    public function summary(): string
    {
        if ($this->isTest()) {
            return 'The channel "'.($this->data['data']['channel'] ?? '').'" works. Real alerts will look like this.';
        }

        return Str::limit((string) $this->data['issue']['title'], 250);
    }

    /**
     * The facts under the summary, as label and value pairs.
     *
     * @return array<string, string>
     */
    public function facts(): array
    {
        if ($this->isTest()) {
            return [];
        }

        return array_filter([
            'Level' => $this->data['issue']['level'],
            'Culprit' => $this->data['issue']['culprit'],
            'Environment' => $this->data['event']['environment'] ?? null,
            'Release' => $this->data['event']['release'] ?? null,
            'Events' => number_format((int) $this->data['issue']['times_seen']),
            'Rule' => $this->data['rule']['name'] ?? null,
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }

    public function url(): ?string
    {
        return $this->data['issue']['url'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
