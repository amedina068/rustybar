<?php

namespace App\Mcp\Tools;

use App\Actions\Issues\AssignIssue;
use App\Models\User;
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

#[Name('assign-issue')]
#[Title('Assign an issue')]
#[Description('Assigns an issue to a member of the organization of its project, by email. Give an empty assignee_email to remove the assignee. The assignee must already be a member of the organization.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class AssignIssueTool extends ProductTool
{
    public function ability(): string
    {
        return TokenAbilities::ISSUES_WRITE;
    }

    public function handle(Request $request, AssignIssue $assign): Response|ResponseFactory
    {
        return $this->run($request, function (User $user) use ($request, $assign): Response|ResponseFactory {
            $input = $request->validate([
                'issue_id' => ['required', 'integer'],
                'assignee_email' => ['nullable', 'string', 'max:255'],
            ]);

            $issue = self::findIssue($user, (int) $input['issue_id']);

            if (! $issue) {
                return self::issueNotFound((int) $input['issue_id']);
            }

            $email = trim((string) ($input['assignee_email'] ?? ''));
            $assignee = null;

            if ($email !== '') {
                $assignee = $issue->project->organization->users()->where('email', $email)->first();

                if (! $assignee instanceof User) {
                    return self::error('assignee_not_member', "No member of the organization of this project has the email `{$email}`.", 'Assign the issue to a member of the organization. An owner can invite a person on the dashboard.');
                }
            }

            return self::ok(['issue' => self::summary($assign->handle($issue, $user, $assignee))]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'issue_id' => $schema->integer()->description('The id from list-issues.')->required(),
            'assignee_email' => $schema->string()->description('The email of the member. An empty value removes the assignee.'),
        ];
    }
}
