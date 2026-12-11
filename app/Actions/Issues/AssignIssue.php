<?php

namespace App\Actions\Issues;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Assigns an issue to a member of the organization of its project, or
 * removes the assignee when $assignee is null.
 */
class AssignIssue
{
    use RecordsIssueActivity;

    public function handle(Issue $issue, User $actor, ?User $assignee): Issue
    {
        Gate::forUser($actor)->authorize('update', $issue);

        if ($assignee !== null && ! Gate::forUser($assignee)->allows('view', $issue)) {
            throw ValidationException::withMessages([
                'assignee_id' => 'The assignee must be a member of the organization of the project.',
            ]);
        }

        return DB::transaction(function () use ($issue, $actor, $assignee): Issue {
            $issue->forceFill(['assigned_user_id' => $assignee?->id])->save();

            $assignee === null
                ? $this->recordActivity($issue, $actor, 'unassigned')
                : $this->recordActivity($issue, $actor, 'assigned', ['assignee_id' => $assignee->id, 'assignee_name' => $assignee->name]);

            return $issue->setRelation('assignee', $assignee);
        });
    }
}
