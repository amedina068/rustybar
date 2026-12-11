<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Issue;
use App\Models\Project;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Shared checks of the REST API. A project or an issue of another
 * organization answers 404, as on the dashboard.
 */
trait ApiHelpers
{
    public const MAX_PER_PAGE = 100;

    protected function viewableProject(Request $request, Project $project): Project
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $project), 404);

        return $project;
    }

    protected function viewableIssue(Request $request, Issue $issue): Issue
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $issue), 404);

        return $issue;
    }

    protected function perPage(Request $request): int
    {
        return max(1, min(self::MAX_PER_PAGE, (int) $request->query('per_page', 25)));
    }

    /**
     * @param  CursorPaginator<int, mixed>  $paginator
     * @return array{next_cursor: string|null, per_page: int}
     */
    protected function cursorMeta(CursorPaginator $paginator): array
    {
        return [
            'next_cursor' => $paginator->nextCursor()?->encode(),
            'per_page' => $paginator->perPage(),
        ];
    }
}
