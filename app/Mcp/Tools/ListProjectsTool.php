<?php

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Models\User;
use App\Support\Instance\Projects;
use App\Support\TokenAbilities;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-projects')]
#[Title('List projects')]
#[Description('Lists the projects of your organizations: id, name, slug, platform, organization, the count of unresolved issues, the time of the last issue, the Sentry DSN and the Rollbar endpoint and token. Only an owner or an admin with a projects:write token gets the Rollbar server token. Other callers get a masked value (access_token_masked is true). Use the slug or the id as the project argument of list-issues and list-releases.')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListProjectsTool extends ProductTool
{
    public function ability(): string
    {
        return TokenAbilities::PROJECTS_READ;
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->run($request, fn (User $user) => self::ok([
            'projects' => self::projects($user)->with('organization')->orderBy('id')->get()
                ->map(fn (Project $project): array => Projects::describe($project, $user))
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
