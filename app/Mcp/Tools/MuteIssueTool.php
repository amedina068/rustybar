<?php

namespace App\Mcp\Tools;

use App\Actions\Issues\MuteIssue;
use App\Models\User;
use App\Support\TokenAbilities;
use Carbon\CarbonImmutable;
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

#[Name('mute-issue')]
#[Title('Mute an issue')]
#[Description('Mutes an issue: its events still count, but it sends no alert. Use it for a known error that nobody can fix now. Give for_hours or until to mute it for a time. Without them, the issue stays muted until unresolve-issue.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class MuteIssueTool extends ProductTool
{
    public function ability(): string
    {
        return TokenAbilities::ISSUES_WRITE;
    }

    public function handle(Request $request, MuteIssue $mute): Response|ResponseFactory
    {
        return $this->run($request, function (User $user) use ($request, $mute): Response|ResponseFactory {
            $input = $request->validate([
                'issue_id' => ['required', 'integer'],
                'for_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
                'until' => ['nullable', 'date', 'after:now'],
            ]);

            $issue = self::findIssue($user, (int) $input['issue_id']);

            if (! $issue) {
                return self::issueNotFound((int) $input['issue_id']);
            }

            $until = match (true) {
                isset($input['for_hours']) => CarbonImmutable::now()->addHours((int) $input['for_hours']),
                isset($input['until']) => CarbonImmutable::parse($input['until']),
                default => null,
            };

            return self::ok(['issue' => self::summary($mute->handle($issue, $user, $until))]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'issue_id' => $schema->integer()->description('The id from list-issues.')->required(),
            'for_hours' => $schema->integer()->description('Mute for this many hours (1 to 8760).'),
            'until' => $schema->string()->description('Mute until this time, in ISO 8601, for example 2026-12-31T00:00:00Z.'),
        ];
    }
}
