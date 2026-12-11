<?php

namespace App\Http\Controllers\Projects;

use App\Actions\Projects\CreateProject;
use App\Enums\IssueStatus;
use App\Http\Controllers\Concerns\AuthorizesProjects;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Support\CurrentOrganization;
use App\Support\IssueDetail;
use App\Support\Platforms;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The project list of the organization, and the creation of a project.
 */
class ProjectController extends Controller
{
    use AuthorizesProjects;

    public function index(Request $request): Response
    {
        $organization = CurrentOrganization::for($request->user());

        if ($organization === null) {
            return Inertia::render('projects/Index', ['projects' => [], 'can' => ['create' => false]]);
        }

        $projects = $organization->projects()->orderBy('name')->get();
        $ids = $projects->modelKeys();

        $unresolved = DB::table('issues')
            ->whereIn('project_id', $ids)
            ->where('status', IssueStatus::Unresolved->value)
            ->groupBy('project_id')
            ->selectRaw('project_id, count(*) as aggregate')
            ->pluck('aggregate', 'project_id');

        $lastSeen = DB::table('issues')
            ->whereIn('project_id', $ids)
            ->groupBy('project_id')
            ->selectRaw('project_id, max(last_seen) as aggregate')
            ->pluck('aggregate', 'project_id');

        $sparklines = $this->sparklines($ids);

        return Inertia::render('projects/Index', [
            'projects' => $projects->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'slug' => $project->slug,
                'platform' => $project->platform,
                'unresolved_count' => (int) ($unresolved[$project->id] ?? 0),
                'events_24h' => array_sum($sparklines[$project->id]),
                'sparkline' => $sparklines[$project->id],
                'last_seen' => isset($lastSeen[$project->id]) ? IssueDetail::time(CarbonImmutable::parse((string) $lastSeen[$project->id], 'UTC')) : null,
            ])->all(),
            'can' => ['create' => Gate::allows('createProject', $organization)],
        ]);
    }

    public function create(Request $request): Response
    {
        $organization = CurrentOrganization::orFail($request->user());
        Gate::authorize('createProject', $organization);

        return Inertia::render('projects/Create', [
            'platforms' => Platforms::options(),
        ]);
    }

    public function store(Request $request, CreateProject $createProject): RedirectResponse
    {
        $organization = CurrentOrganization::orFail($request->user());
        Gate::authorize('createProject', $organization);

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'platform' => ['required', 'string', Rule::in(array_keys(Platforms::ALL))],
        ]);

        $project = $createProject->handle($organization, trim($input['name']), $input['platform']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Project {$project->name} created."]);

        // The first-run page shows the DSN and the SDK snippets.
        return Route::has('projects.first-event')
            ? redirect()->route('projects.first-event', $project)
            : redirect()->route('projects.keys.index', $project);
    }

    public function show(Request $request, Project $project): RedirectResponse
    {
        $this->ensureCanView($request, $project);

        return redirect()->route('projects.issues.index', $project);
    }

    /**
     * The events of the last 24 hours of each project, from the hourly
     * counts, oldest hour first.
     *
     * @param  list<int>  $projectIds
     * @return array<int, list<int>>
     */
    private function sparklines(array $projectIds): array
    {
        $start = CarbonImmutable::now('UTC')->startOfHour()->subHours(23);
        $result = array_fill_keys($projectIds, array_fill(0, 24, 0));

        if ($projectIds === []) {
            return $result;
        }

        DB::table('issue_hourly_counts')
            ->select('project_id', 'hour', DB::raw('sum(count) as total'))
            ->whereIn('project_id', $projectIds)
            ->where('hour', '>=', $start->format('Y-m-d H:i:s'))
            ->groupBy('project_id', 'hour')
            ->get()
            ->each(function (object $row) use (&$result, $start): void {
                $index = (int) $start->diffInHours(CarbonImmutable::parse((string) $row->hour, 'UTC'));

                if ($index >= 0 && $index < 24) {
                    $result[(int) $row->project_id][$index] += (int) $row->total;
                }
            });

        return $result;
    }
}
