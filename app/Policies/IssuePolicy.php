<?php

namespace App\Policies;

use App\Models\Issue;
use App\Models\User;
use App\Policies\Concerns\ChecksOrganizationRole;
use Illuminate\Support\Facades\DB;

/**
 * Each member of the organization of the project can read an issue and
 * change its state, its assignee and its comments.
 */
class IssuePolicy
{
    use ChecksOrganizationRole;

    public function view(User $user, Issue $issue): bool
    {
        return $this->isMember($user, $this->organizationId($issue));
    }

    public function update(User $user, Issue $issue): bool
    {
        return $this->isMember($user, $this->organizationId($issue));
    }

    private function organizationId(Issue $issue): int
    {
        if ($issue->relationLoaded('project')) {
            return $issue->project->organization_id;
        }

        return (int) DB::table('projects')->where('id', $issue->project_id)->value('organization_id');
    }
}
