<?php

namespace App\Actions\Issues;

use App\Models\Issue;
use App\Models\IssueActivity;
use App\Models\User;

/**
 * Writes one row of the activity log of an issue. The types are the
 * constants of this trait. The dispatcher also writes `unmuted` with no
 * user when a mute ends.
 */
trait RecordsIssueActivity
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    protected function recordActivity(Issue $issue, ?User $actor, string $type, ?array $data = null): IssueActivity
    {
        return IssueActivity::query()->create([
            'issue_id' => $issue->id,
            'user_id' => $actor?->id,
            'type' => $type,
            'data' => $data,
        ]);
    }
}
