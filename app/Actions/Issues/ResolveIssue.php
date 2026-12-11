<?php

namespace App\Actions\Issues;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Resolves an issue. With a release, the issue is resolved in that release:
 * the Rust ingest reopens it only for an event of another release. "Resolve
 * in the next release" passes the latest release of the issue.
 */
class ResolveIssue
{
    use RecordsIssueActivity;

    public function handle(Issue $issue, User $actor, ?string $inRelease = null): Issue
    {
        Gate::forUser($actor)->authorize('update', $issue);

        $inRelease = $inRelease === null ? null : (trim($inRelease) ?: null);

        return DB::transaction(function () use ($issue, $actor, $inRelease): Issue {
            $issue->forceFill([
                'status' => IssueStatus::Resolved,
                'is_regression' => false,
                'resolved_at' => now(),
                'resolved_in_release' => $inRelease,
                'muted_until' => null,
            ])->save();

            $inRelease === null
                ? $this->recordActivity($issue, $actor, 'resolved')
                : $this->recordActivity($issue, $actor, 'resolved_in_release', ['release' => $inRelease]);

            return $issue;
        });
    }
}
