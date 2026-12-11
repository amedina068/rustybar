<?php

namespace App\Mcp\Admin\Tools;

use App\Mcp\Admin\AdminTool;
use App\Models\Project;
use App\Support\Instance\Projects;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-projects')]
#[Title('List projects')]
#[Description('Lists the projects of every organization of this instance: id, name, slug, platform, organization, the count of unresolved issues, the Sentry DSN and the Rollbar endpoint and access token. Give the DSN or the token to the app that must send its errors here. The same data as php artisan rustybar:project:list --json.')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListProjectsTool extends AdminTool
{
    public function handle(Request $request): Response
    {
        return $this->audited($request, fn (): Response => self::ok([
            'projects' => Project::query()->with('organization')->orderBy('id')->get()
                ->map(fn (Project $project): array => Projects::describe($project))
                ->values()->all(),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
