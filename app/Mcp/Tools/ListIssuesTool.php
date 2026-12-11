<?php

namespace App\Mcp\Tools;

use App\Models\Issue;
use App\Models\User;
use App\Queries\IssueSearch;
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

#[Name('list-issues')]
#[Title('List issues')]
#[Description('Lists the issues of one project, with the same filters as the dashboard. An issue is a group of events with the same error. The default is the unresolved issues, the most recent first. Each issue has its id, title, culprit (the function or route where the error starts), level, status, counts and releases. Then call get-issue with the id to read the stack trace and go to the code.')]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListIssuesTool extends ProductTool
{
    /** The filter keys of IssueSearch. */
    private const FILTERS = ['status', 'level', 'environment', 'release', 'query', 'sort'];

    public function ability(): string
    {
        return TokenAbilities::ISSUES_READ;
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->run($request, function (User $user) use ($request): Response|ResponseFactory {
            $input = $request->validate([
                'project' => ['required', 'string', 'max:255'],
                'status' => ['nullable', 'string'],
                'level' => ['nullable'],
                'environment' => ['nullable', 'string'],
                'release' => ['nullable', 'string'],
                'query' => ['nullable', 'string'],
                'sort' => ['nullable', 'string'],
                'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
                'offset' => ['nullable', 'integer', 'min:0'],
            ]);

            $project = self::findProject($user, $input['project']);

            if (! $project) {
                return self::projectNotFound($input['project']);
            }

            $filters = array_filter(
                array_intersect_key($input, array_flip(self::FILTERS)),
                fn (mixed $value): bool => $value !== null && $value !== '',
            );
            $limit = (int) ($input['limit'] ?? 25);
            $offset = (int) ($input['offset'] ?? 0);

            // IssueSearch is the issue search of the dashboard and the REST API.
            $issues = IssueSearch::make($project, $filters)->offset($offset)->limit($limit + 1)->get();

            return self::ok([
                'project' => ['id' => $project->id, 'slug' => $project->slug],
                'issues' => $issues->take($limit)->map(fn (Issue $issue): array => self::summary($issue))->values()->all(),
                'has_more' => $issues->count() > $limit,
                'next_offset' => $issues->count() > $limit ? $offset + $limit : null,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('The project id or slug from list-projects, or organization-slug/project-slug.')->required(),
            'status' => $schema->string()->enum(['unresolved', 'resolved', 'muted', 'all'])->description('The default is unresolved.'),
            'level' => $schema->string()->enum(['fatal', 'error', 'warning', 'info', 'debug'])->description('Show only the issues of this level.'),
            'environment' => $schema->string()->description('Show only the issues with an event in this environment, for example production.'),
            'release' => $schema->string()->description('Show only the issues with an event in this release.'),
            'query' => $schema->string()->description('Text in the title or the culprit. The case does not matter.'),
            'sort' => $schema->string()->enum(['last_seen', 'first_seen', 'events', 'users'])->description('The default is last_seen. The order is always descending.'),
            'limit' => $schema->integer()->description('The maximum number of issues (1 to 100, default 25).'),
            'offset' => $schema->integer()->description('Skip this many issues. Use next_offset of the last call to read the next page.'),
        ];
    }
}
