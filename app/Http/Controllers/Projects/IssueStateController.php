<?php

namespace App\Http\Controllers\Projects;

use App\Actions\Issues\AssignIssue;
use App\Actions\Issues\CommentOnIssue;
use App\Actions\Issues\MuteIssue;
use App\Actions\Issues\ResolveIssue;
use App\Actions\Issues\UnresolveIssue;
use App\Http\Controllers\Concerns\AuthorizesProjects;
use App\Http\Controllers\Controller;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The actions of the issue page and the bulk actions of the issue list.
 * Each one calls a shared action of App\Actions\Issues.
 */
class IssueStateController extends Controller
{
    use AuthorizesProjects;

    public const BULK_LIMIT = 100;

    public function status(Request $request, Project $project, Issue $issue): RedirectResponse
    {
        $this->ensureCanView($request, $project);

        $input = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'resolved_next_release', 'unresolved', 'muted'])],
            'muted_until' => ['nullable', 'date'],
        ]);

        $this->apply($issue, $request->user(), $input['status'], $input['muted_until'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => match ($input['status']) {
            'resolved' => 'Issue resolved.',
            'resolved_next_release' => "Issue resolved in {$issue->resolved_in_release}.",
            'unresolved' => 'Issue unresolved.',
            'muted' => 'Issue muted.',
        }]);

        return back();
    }

    public function assign(Request $request, Project $project, Issue $issue, AssignIssue $assign): RedirectResponse
    {
        $this->ensureCanView($request, $project);

        $input = $request->validate(['assignee_id' => ['nullable', 'integer']]);
        $assign->handle($issue, $request->user(), $this->assignee($input['assignee_id'] ?? null));

        Inertia::flash('toast', ['type' => 'success', 'message' => $issue->assigned_user_id === null ? 'Assignee removed.' : 'Issue assigned.']);

        return back();
    }

    public function comment(Request $request, Project $project, Issue $issue, CommentOnIssue $comment): RedirectResponse
    {
        $this->ensureCanView($request, $project);

        $input = $request->validate(['body' => ['required', 'string', 'max:'.CommentOnIssue::MAX_LENGTH]]);
        $comment->handle($issue, $request->user(), $input['body']);

        return back();
    }

    /**
     * Resolves, mutes, opens or assigns many issues of the project.
     */
    public function bulk(Request $request, Project $project, AssignIssue $assign): RedirectResponse
    {
        $this->ensureCanView($request, $project);

        $input = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::BULK_LIMIT],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['resolve', 'unresolve', 'mute', 'assign'])],
            'assignee_id' => ['nullable', 'integer'],
        ]);

        $issues = $project->issues()->whereIn('id', $input['ids'])->get();
        $assignee = $input['action'] === 'assign' ? $this->assignee($input['assignee_id'] ?? null) : null;

        DB::transaction(function () use ($issues, $input, $request, $assign, $assignee): void {
            foreach ($issues as $issue) {
                match ($input['action']) {
                    'resolve' => app(ResolveIssue::class)->handle($issue, $request->user()),
                    'unresolve' => app(UnresolveIssue::class)->handle($issue, $request->user()),
                    'mute' => app(MuteIssue::class)->handle($issue, $request->user()),
                    'assign' => $assign->handle($issue, $request->user(), $assignee),
                };
            }
        });

        $count = $issues->count();
        $noun = $count === 1 ? 'issue' : 'issues';

        Inertia::flash('toast', ['type' => 'success', 'message' => match ($input['action']) {
            'resolve' => "{$count} {$noun} resolved.",
            'unresolve' => "{$count} {$noun} unresolved.",
            'mute' => "{$count} {$noun} muted.",
            'assign' => "{$count} {$noun} assigned.",
        }]);

        return back();
    }

    private function apply(Issue $issue, User $actor, string $status, ?string $mutedUntil): void
    {
        match ($status) {
            'resolved' => app(ResolveIssue::class)->handle($issue, $actor),
            'resolved_next_release' => app(ResolveIssue::class)->handle($issue, $actor, $issue->last_release ?? throw ValidationException::withMessages([
                'status' => 'The issue has no release. Resolve it with no release.',
            ])),
            'unresolved' => app(UnresolveIssue::class)->handle($issue, $actor),
            'muted' => app(MuteIssue::class)->handle($issue, $actor, $mutedUntil === null ? null : CarbonImmutable::parse($mutedUntil)->utc()),
        };
    }

    private function assignee(?int $id): ?User
    {
        if ($id === null) {
            return null;
        }

        return User::query()->find($id) ?? throw ValidationException::withMessages([
            'assignee_id' => 'The assignee must be a member of the organization of the project.',
        ]);
    }
}
