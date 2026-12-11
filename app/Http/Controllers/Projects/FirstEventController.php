<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectKey;
use App\Support\SdkSnippets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The first-run page of a project. It shows the DSN, the Rollbar token, the
 * SDK snippets and a test command. The page polls the firstEvent prop and
 * shows "First event received" when the first event exists.
 */
class FirstEventController extends Controller
{
    public function __invoke(Request $request, Project $project): Response
    {
        // A project of another organization answers 404, so the page does
        // not show that the project exists.
        abort_unless(
            $request->user()?->organizations()->whereKey($project->organization_id)->exists(),
            404,
        );

        return Inertia::render('projects/FirstEvent', [
            'project' => fn (): array => ['id' => $project->id, 'name' => $project->name],
            'connection' => fn (): array => $project->connectionDetails(),
            'snippets' => fn (): array => SdkSnippets::render($this->snippetValues($project)),
            'firstEvent' => fn (): ?array => $this->firstEvent($project),
            'dashboardUrl' => fn (): string => route('dashboard'),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function snippetValues(Project $project): array
    {
        $connection = $project->connectionDetails();
        $dsn = (string) $connection['dsn'];
        $appUrl = rtrim((string) config('app.url'), '/');
        $serverToken = $connection['rollbar_access_token'] ?? '<post_server_item token>';

        $clientToken = $project->keys()
            ->where('kind', ProjectKey::KIND_ROLLBAR)
            ->where('scope', ProjectKey::SCOPE_POST_CLIENT_ITEM)
            ->where('is_active', true)
            ->orderBy('id')
            ->value('public_key');

        return [
            'DSN' => $dsn,
            'SENTRY_KEY' => (string) parse_url($dsn, PHP_URL_USER),
            'ENVELOPE_URL' => "{$appUrl}/api/{$project->id}/envelope/",
            'ROLLBAR_TOKEN' => $serverToken,
            'ROLLBAR_CLIENT_TOKEN' => is_string($clientToken) ? $clientToken : $serverToken,
            'ROLLBAR_API' => "{$appUrl}/api/1/",
            'ROLLBAR_ITEM_URL' => $connection['rollbar_endpoint'],
        ];
    }

    /**
     * The oldest event of the project, or null. The query uses the
     * (project_id, received_at) index of the events table.
     *
     * @return array{issue_id: int, title: string|null, received_at: string}|null
     */
    private function firstEvent(Project $project): ?array
    {
        $event = DB::table('events')
            ->where('project_id', $project->id)
            ->orderBy('received_at')
            ->orderBy('id')
            ->first(['issue_id', 'received_at']);

        if ($event === null) {
            return null;
        }

        $title = DB::table('issues')->where('id', $event->issue_id)->value('title');

        return [
            'issue_id' => (int) $event->issue_id,
            'title' => is_string($title) ? $title : null,
            'received_at' => (string) $event->received_at,
        ];
    }
}
