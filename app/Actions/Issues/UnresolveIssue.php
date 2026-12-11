<?php

namespace App\Actions\Issues;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Opens a resolved or muted issue again.
 */
class UnresolveIssue
{
    use RecordsIssueActivity;

    public function handle(Issue $issue, User $actor): Issue
    {
        Gate::forUser($actor)->authorize('update', $issue);

        return DB::transaction(function () use ($issue, $actor): Issue {
            $issue->forceFill([
                'status' => IssueStatus::Unresolved,
                'resolved_at' => null,
                'resolved_in_release' => null,
                'muted_until' => null,
            ])->save();

            $this->recordActivity($issue, $actor, 'unresolved');

            return $issue;
        });
    }
}
