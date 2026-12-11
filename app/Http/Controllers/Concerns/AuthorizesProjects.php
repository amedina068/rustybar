<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A project of another organization answers 404, so a page never shows
 * that the project exists. A member without the role for an action gets
 * 403.
 */
trait AuthorizesProjects
{
    protected function ensureCanView(Request $request, Project $project): void
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $project), 404);
    }

    protected function ensureCan(Request $request, string $ability, Project $project): void
    {
        $this->ensureCanView($request, $project);

        Gate::forUser($request->user())->authorize($ability, $project);
    }
}
