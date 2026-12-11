<?php

namespace App\Actions\Issues;

use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Adds a comment to an issue. The body is plain text of 1 to 10,000
 * characters.
 */
class CommentOnIssue
{
    use RecordsIssueActivity;

    public const MAX_LENGTH = 10000;

    public function handle(Issue $issue, User $actor, string $body): IssueComment
    {
        Gate::forUser($actor)->authorize('update', $issue);

        $body = trim($body);

        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw ValidationException::withMessages([
                'body' => 'The comment must have 1 to '.number_format(self::MAX_LENGTH).' characters.',
            ]);
        }

        return DB::transaction(function () use ($issue, $actor, $body): IssueComment {
            $comment = IssueComment::query()->create([
                'issue_id' => $issue->id,
                'user_id' => $actor->id,
                'body' => $body,
            ]);

            $this->recordActivity($issue, $actor, 'commented', ['comment_id' => $comment->id]);

            return $comment->setRelation('user', $actor);
        });
    }
}
