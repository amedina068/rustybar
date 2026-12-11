<?php

namespace App\Alerts;

use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Enums\SignalKind;
use App\Jobs\SendAlertNotification;
use App\Models\AlertRule;
use App\Models\Event;
use App\Models\Issue;
use App\Models\IssueSignal;
use App\Models\NotificationChannel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads the issue_signals rows that the Rust ingest wrote, matches them to
 * the active alert rules, and queues one notification for each channel.
 *
 * A rule matches a signal when:
 *
 * - its trigger is the kind of the signal (a threshold signal names its rule),
 * - its environment is empty or is the environment of the event,
 * - its min_level is empty or the issue level is as severe or more severe,
 * - for a threshold rule, the cooldown since the last alert has passed.
 *
 * A muted issue sends no alert. Each signal gets processed_at, also when no
 * rule matches. A signal that fails 5 times also gets processed_at.
 */
final class AlertDispatcher
{
    public const BATCH = 500;

    public const MAX_ATTEMPTS = 5;

    private const SEVERITY = ['debug' => 1, 'info' => 2, 'warning' => 3, 'error' => 4, 'fatal' => 5];

    /**
     * @return array{signals: int, notifications: int, skipped: int, failed: int}
     */
    public function run(int $limit = self::BATCH): array
    {
        $result = ['signals' => 0, 'notifications' => 0, 'skipped' => 0, 'failed' => 0];

        // One dispatcher at a time. The lock ends by itself if the process dies.
        $lock = Cache::lock('rustybar:alerts:dispatch', 120);

        if (! $lock->get()) {
            return $result;
        }

        try {
            $signals = IssueSignal::query()->whereNull('processed_at')->orderBy('id')->limit($limit)->get();

            if ($signals->isEmpty()) {
                return $result;
            }

            $issues = Issue::query()->with('project')->whereIn('id', $signals->pluck('issue_id')->unique())->get()->keyBy('id');
            $rules = AlertRule::query()
                ->where('is_active', true)
                ->whereIn('project_id', $signals->pluck('project_id')->unique())
                ->with(['channels' => fn ($query) => $query->where('is_active', true)])
                ->get()
                ->groupBy('project_id');

            foreach ($signals as $signal) {
                $result['signals']++;

                try {
                    $sent = $this->dispatch($signal, $issues->get($signal->issue_id), $rules->get($signal->project_id, collect()));
                    $sent === 0 ? $result['skipped']++ : $result['notifications'] += $sent;

                    $signal->forceFill(['processed_at' => now(), 'attempts' => $signal->attempts + 1])->save();
                } catch (Throwable $exception) {
                    $result['failed']++;
                    report($exception);

                    $attempts = $signal->attempts + 1;
                    $signal->forceFill([
                        'attempts' => $attempts,
                        'processed_at' => $attempts >= self::MAX_ATTEMPTS ? now() : null,
                    ])->save();

                    if ($attempts >= self::MAX_ATTEMPTS) {
                        Log::warning("The alert dispatcher stopped signal {$signal->id} after {$attempts} attempts.");
                    }
                }
            }
        } finally {
            $lock->release();
        }

        return $result;
    }

    /**
     * Queues the notifications of one signal and returns their count.
     *
     * @param  Collection<int, AlertRule>  $rules
     */
    private function dispatch(IssueSignal $signal, ?Issue $issue, Collection $rules): int
    {
        if ($issue === null || $issue->status === IssueStatus::Muted) {
            return 0;
        }

        $event = $this->event($signal);
        $matched = $rules->filter(fn (AlertRule $rule): bool => $this->matches($rule, $signal, $issue, $event));

        if ($matched->isEmpty()) {
            return 0;
        }

        $channels = $matched->flatMap(fn (AlertRule $rule): Collection => $rule->channels)->unique('id');
        $ruleName = $matched->pluck('name')->implode(', ');

        DB::transaction(function () use ($signal, $issue, $event, $ruleName, $channels, $matched): void {
            $message = AlertMessage::fromSignal($signal, $issue, $issue->project, $event, $ruleName)->toArray();

            /** @var NotificationChannel $channel */
            foreach ($channels as $channel) {
                SendAlertNotification::dispatch($channel->id, $message);
            }

            AlertRule::query()->whereKey($matched->pluck('id')->all())->update(['last_fired_at' => now()]);
        });

        return $channels->count();
    }

    /**
     * @param  array{environment: string|null, release: string|null}  $event
     */
    private function matches(AlertRule $rule, IssueSignal $signal, Issue $issue, array $event): bool
    {
        if ($rule->trigger !== $signal->kind) {
            return false;
        }

        if ($signal->kind === SignalKind::Threshold) {
            if ($signal->alert_rule_id !== $rule->id) {
                return false;
            }

            if ($rule->last_fired_at !== null && $rule->last_fired_at->gt(now()->subMinutes($rule->cooldown_minutes))) {
                return false;
            }
        }

        if ($rule->environment !== null && $rule->environment !== $event['environment']) {
            return false;
        }

        return $rule->min_level === null || $this->severity($issue->level) >= $this->severity($rule->min_level);
    }

    private function severity(Level $level): int
    {
        return self::SEVERITY[$level->value];
    }

    /**
     * The environment and the release of the event of the signal. The
     * retention job can delete the event, then both are null.
     *
     * @return array{environment: string|null, release: string|null}
     */
    private function event(IssueSignal $signal): array
    {
        $row = $signal->event_id === null ? null : Event::query()
            ->where('project_id', $signal->project_id)
            ->where('event_id', $signal->event_id)
            ->toBase()
            ->first(['environment', 'release']);

        return ['environment' => $row?->environment, 'release' => $row?->release];
    }
}
