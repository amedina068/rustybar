<?php

namespace App\Actions\Issues;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Mutes an issue. A muted issue gets its events, but it sends no alert.
 * With an end time, `rustybar:issues:unmute` opens the issue again at that
 * time.
 */
class MuteIssue
{
    use RecordsIssueActivity;

    public function handle(Issue $issue, User $actor, ?CarbonInterface $until = null): Issue
    {
        Gate::forUser($actor)->authorize('update', $issue);

        if ($until !== null && $until->isPast()) {
            throw ValidationException::withMessages([
                'muted_until' => 'The end of the mute must be in the future.',
            ]);
        }

        $until = $until?->copy()->utc()->startOfSecond();

        return DB::transaction(function () use ($issue, $actor, $until): Issue {
            $issue->forceFill([
                'status' => IssueStatus::Muted,
                'muted_until' => $until,
            ])->save();

            $this->recordActivity($issue, $actor, 'muted', $until === null ? null : ['until' => $until->format('Y-m-d\TH:i:s\Z')]);

            return $issue;
        });
    }
}
