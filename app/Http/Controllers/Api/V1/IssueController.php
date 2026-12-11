<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Issues\AssignIssue;
use App\Actions\Issues\CommentOnIssue;
use App\Actions\Issues\MuteIssue;
use App\Actions\Issues\ResolveIssue;
use App\Actions\Issues\UnresolveIssue;
use App\Http\Controllers\Api\V1\Concerns\ApiHelpers;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Project;
use App\Models\User;
use App\Queries\IssueSearch;
use App\Support\IssueDetail;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Group('Issues', 'An issue is a group of events with the same fingerprint. Resolve, mute, assign and comment on issues.', weight: 2)]
class IssueController extends Controller
{
    use ApiHelpers;

    /**
     * List issues.
     *
     * Returns the issues of a project. The filters are the same as on the
     * dashboard. With no `status`, the list has the unresolved issues. The
     * order is descending. The list uses cursor pagination.
     */
    #[QueryParameter('status', 'unresolved, resolved, muted or all.', type: 'string', default: 'unresolved')]
    #[QueryParameter('level', 'One level: fatal, error, warning, info or debug.', type: 'string')]
    #[QueryParameter('environment', 'Only the issues with an event in this environment.', type: 'string')]
    #[QueryParameter('release', 'Only the issues with an event in this release.', type: 'string')]
    #[QueryParameter('query', 'Text in the title or the culprit. The case does not matter.', type: 'string')]
    #[QueryParameter('sort', 'last_seen, first_seen, events or users.', type: 'string', default: 'last_seen')]
    #[QueryParameter('per_page', 'From 1 to 100.', type: 'int', default: 25)]
    #[QueryParameter('cursor', 'The `meta.next_cursor` value of the previous page.', type: 'string')]
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->viewableProject($request, $project);

        $issues = IssueSearch::make($project, $request->only(['status', 'level', 'environment', 'release', 'query', 'sort']))
            ->with('assignee:id,name,email')
            ->cursorPaginate($this->perPage($request))
            ->withQueryString();

        return response()->json([
            'data' => collect($issues->items())->map(fn (Issue $issue): array => IssueDetail::issue($issue))->all(),
            'meta' => $this->cursorMeta($issues),
        ]);
    }

    /**
     * Get an issue.
     *
     * Returns the issue with its latest event: the exception chain, the
     * frames (the most recent call first), the breadcrumbs, the tags, the
     * user, the request, the contexts and the Laravel context. Send `event`
     * to get another event of the issue.
     */
    #[QueryParameter('event', 'The event id (a UUID) of another event of this issue.', type: 'string')]
    public function show(Request $request, Issue $issue): JsonResponse
    {
        $this->viewableIssue($request, $issue);

        $event = null;

        if (is_string($eventId = $request->query('event')) && $eventId !== '') {
            $event = $issue->events()->where('event_id', strtolower($eventId))->first();
            abort_if($event === null, 404);
        }

        return response()->json(['data' => IssueDetail::for($issue, $event)]);
    }

    /**
     * Update an issue.
     *
     * Changes the status or the assignee. Send `status` with `resolved`,
     * `unresolved` or `muted`. With `resolved`, send `in_release` to resolve
     * the issue in a release, or `in_next_release: true` for the latest
     * release of the issue. With `muted`, `muted_until` is optional. Send
     * `assignee_id` (a user id, or null) to change the assignee.
     */
    public function update(Request $request, Issue $issue): JsonResponse
    {
        $this->viewableIssue($request, $issue);
        $user = $request->user();

        $input = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(['resolved', 'unresolved', 'muted'])],
            'in_release' => ['nullable', 'string', 'max:200'],
            'in_next_release' => ['sometimes', 'boolean'],
            'muted_until' => ['nullable', 'date'],
            'assignee_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        if (! array_key_exists('status', $input) && ! array_key_exists('assignee_id', $input)) {
            throw ValidationException::withMessages(['status' => 'Send status, assignee_id, or both.']);
        }

        DB::transaction(function () use ($input, $issue, $user): void {
            if (array_key_exists('status', $input)) {
                match ($input['status']) {
                    'resolved' => app(ResolveIssue::class)->handle($issue, $user, ($input['in_next_release'] ?? false)
                        ? ($issue->last_release ?? throw ValidationException::withMessages(['in_next_release' => 'The issue has no release.']))
                        : ($input['in_release'] ?? null)),
                    'unresolved' => app(UnresolveIssue::class)->handle($issue, $user),
                    'muted' => app(MuteIssue::class)->handle($issue, $user, isset($input['muted_until']) ? CarbonImmutable::parse($input['muted_until'])->utc() : null),
                };
            }

            if (array_key_exists('assignee_id', $input)) {
                $assignee = $input['assignee_id'] === null ? null : (User::query()->find((int) $input['assignee_id'])
                    ?? throw ValidationException::withMessages(['assignee_id' => 'The assignee must be a member of the organization of the project.']));

                app(AssignIssue::class)->handle($issue, $user, $assignee);
            }
        });

        return response()->json(['data' => IssueDetail::issue($issue->fresh() ?? $issue)]);
    }

    /**
     * List comments.
     *
     * Returns the comments of an issue, oldest first. This list has no
     * pagination.
     */
    public function comments(Request $request, Issue $issue): JsonResponse
    {
        $this->viewableIssue($request, $issue);

        return response()->json([
            'data' => $issue->comments()->with('user:id,name,email')->orderBy('id')->get()
                ->map(fn (IssueComment $comment): array => self::commentData($comment))->all(),
        ]);
    }

    /**
     * Comment on an issue.
     *
     * Adds a plain text comment of 1 to 10,000 characters as the token user.
     */
    public function comment(Request $request, Issue $issue, CommentOnIssue $commentOnIssue): JsonResponse
    {
        $this->viewableIssue($request, $issue);

        $input = $request->validate(['body' => ['required', 'string', 'max:'.CommentOnIssue::MAX_LENGTH]]);
        $comment = $commentOnIssue->handle($issue, $request->user(), $input['body']);

        return response()->json(['data' => self::commentData($comment)], 201);
    }

    /**
     * List events.
     *
     * Returns the stored events of an issue, newest first, with no payload.
     * Get the full event with the `event` parameter of "Get an issue". The
     * list uses cursor pagination.
     */
    #[QueryParameter('per_page', 'From 1 to 100.', type: 'int', default: 25)]
    #[QueryParameter('cursor', 'The `meta.next_cursor` value of the previous page.', type: 'string')]
    public function events(Request $request, Issue $issue): JsonResponse
    {
        $this->viewableIssue($request, $issue);

        $events = $issue->events()
            ->select(['id', 'project_id', 'issue_id', 'event_id', 'received_at', 'occurred_at', 'environment', 'release', 'level', 'platform', 'user_id', 'payload_size'])
            ->orderByDesc('id')
            ->cursorPaginate($this->perPage($request));

        return response()->json([
            'data' => collect($events->items())->map(fn (Event $event): array => self::eventData($event))->all(),
            'meta' => $this->cursorMeta($events),
        ]);
    }

    /**
     * @return array{id: int, body: string, user: array{id: int, name: string, email: string}|null, created_at: string|null}
     */
    private static function commentData(IssueComment $comment): array
    {
        return [
            'id' => $comment->id,
            'body' => $comment->body,
            'user' => $comment->user === null ? null : ['id' => $comment->user->id, 'name' => $comment->user->name, 'email' => $comment->user->email],
            'created_at' => IssueDetail::time($comment->created_at),
        ];
    }

    /**
     * @return array{event_id: string, issue_id: int, received_at: string|null, occurred_at: string|null, environment: string|null, release: string|null, level: string, platform: string|null, user_id: string|null, payload_size: int}
     */
    public static function eventData(Event $event): array
    {
        return [
            'event_id' => $event->event_id,
            'issue_id' => $event->issue_id,
            'received_at' => IssueDetail::time($event->received_at),
            'occurred_at' => IssueDetail::time($event->occurred_at),
            'environment' => $event->environment,
            'release' => $event->release,
            'level' => $event->level->value,
            'platform' => $event->platform,
            'user_id' => $event->user_id,
            'payload_size' => $event->payload_size,
        ];
    }
}
