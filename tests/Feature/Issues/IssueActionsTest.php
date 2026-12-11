<?php

namespace Tests\Feature\Issues;

use App\Actions\Issues\AssignIssue;
use App\Actions\Issues\CommentOnIssue;
use App\Actions\Issues\MuteIssue;
use App\Actions\Issues\ResolveIssue;
use App\Actions\Issues\UnresolveIssue;
use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The shared issue actions. The dashboard, the REST API and the MCP tools
 * call them, so each one checks the policy and writes one activity row.
 */
class IssueActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Issue $issue;

    protected function setUp(): void
    {
        parent::setUp();

        $organization = Organization::factory()->create();
        $this->member = User::factory()->create();
        $organization->users()->attach($this->member, ['role' => Organization::ROLE_MEMBER]);
        $project = Project::factory()->for($organization)->create();
        $this->issue = Issue::factory()->for($project)->create(['last_release' => '2026.12.3']);
    }

    public function test_resolve_sets_the_state_and_writes_the_activity(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');
        $this->issue->forceFill(['is_regression' => true])->save();

        $issue = app(ResolveIssue::class)->handle($this->issue, $this->member);

        $this->assertSame(IssueStatus::Resolved, $issue->status);
        $this->assertFalse($issue->is_regression);
        $this->assertNull($issue->resolved_in_release);
        $this->assertSame('2026-12-11 10:00:00', $issue->fresh()->resolved_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('issue_activity', [
            'issue_id' => $issue->id,
            'user_id' => $this->member->id,
            'type' => 'resolved',
        ]);
    }

    public function test_resolve_in_a_release_keeps_the_release(): void
    {
        $issue = app(ResolveIssue::class)->handle($this->issue, $this->member, '2026.12.3');

        $this->assertSame('2026.12.3', $issue->fresh()->resolved_in_release);
        $activity = $issue->activity()->sole();
        $this->assertSame('resolved_in_release', $activity->type);
        $this->assertSame(['release' => '2026.12.3'], $activity->data);
    }

    public function test_unresolve_clears_the_resolve_and_the_mute_columns(): void
    {
        $this->issue->forceFill([
            'status' => IssueStatus::Resolved,
            'resolved_at' => now(),
            'resolved_in_release' => '2026.12.3',
            'muted_until' => now()->addDay(),
        ])->save();

        $issue = app(UnresolveIssue::class)->handle($this->issue, $this->member)->fresh();

        $this->assertSame(IssueStatus::Unresolved, $issue->status);
        $this->assertNull($issue->resolved_at);
        $this->assertNull($issue->resolved_in_release);
        $this->assertNull($issue->muted_until);
        $this->assertSame('unresolved', $issue->activity()->sole()->type);
    }

    public function test_mute_with_an_end_time(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');

        $issue = app(MuteIssue::class)->handle($this->issue, $this->member, now()->addHours(6))->fresh();

        $this->assertSame(IssueStatus::Muted, $issue->status);
        $this->assertSame('2026-12-11 16:00:00', $issue->muted_until->format('Y-m-d H:i:s'));
        $this->assertSame(['until' => '2026-12-11T16:00:00Z'], $issue->activity()->sole()->data);
    }

    public function test_mute_with_no_end_time(): void
    {
        $issue = app(MuteIssue::class)->handle($this->issue, $this->member)->fresh();

        $this->assertSame(IssueStatus::Muted, $issue->status);
        $this->assertNull($issue->muted_until);
        $this->assertNull($issue->activity()->sole()->data);
    }

    public function test_mute_refuses_an_end_time_in_the_past(): void
    {
        $this->expectException(ValidationException::class);

        app(MuteIssue::class)->handle($this->issue, $this->member, now()->subMinute());
    }

    public function test_assign_to_a_member_and_unassign(): void
    {
        $colleague = User::factory()->create();
        $this->issue->project->organization->users()->attach($colleague, ['role' => Organization::ROLE_ADMIN]);

        $issue = app(AssignIssue::class)->handle($this->issue, $this->member, $colleague);
        $this->assertSame($colleague->id, $issue->fresh()->assigned_user_id);

        $issue = app(AssignIssue::class)->handle($issue, $this->member, null);
        $this->assertNull($issue->fresh()->assigned_user_id);

        $this->assertSame(['assigned', 'unassigned'], $issue->activity()->orderBy('id')->pluck('type')->all());
        $this->assertSame(['assignee_id' => $colleague->id, 'assignee_name' => $colleague->name], $issue->activity()->orderBy('id')->first()->data);
    }

    public function test_assign_refuses_a_user_of_another_organization(): void
    {
        $this->expectException(ValidationException::class);

        app(AssignIssue::class)->handle($this->issue, $this->member, User::factory()->create());
    }

    public function test_comment_creates_the_comment_and_the_activity(): void
    {
        $comment = app(CommentOnIssue::class)->handle($this->issue, $this->member, '  The customer has no email. Fix in the import.  ');

        $this->assertInstanceOf(IssueComment::class, $comment);
        $this->assertSame('The customer has no email. Fix in the import.', $comment->body);
        $this->assertSame($this->member->id, $comment->user_id);
        $this->assertSame(['comment_id' => $comment->id], $this->issue->activity()->sole()->data);
        $this->assertSame('commented', $this->issue->activity()->sole()->type);
    }

    public function test_comment_refuses_an_empty_body(): void
    {
        $this->expectException(ValidationException::class);

        app(CommentOnIssue::class)->handle($this->issue, $this->member, '   ');
    }

    /**
     * @return array<string, array{0: callable(Issue, User): mixed}>
     */
    public static function actions(): array
    {
        return [
            'resolve' => [fn (Issue $issue, User $actor) => app(ResolveIssue::class)->handle($issue, $actor)],
            'unresolve' => [fn (Issue $issue, User $actor) => app(UnresolveIssue::class)->handle($issue, $actor)],
            'mute' => [fn (Issue $issue, User $actor) => app(MuteIssue::class)->handle($issue, $actor)],
            'assign' => [fn (Issue $issue, User $actor) => app(AssignIssue::class)->handle($issue, $actor, null)],
            'comment' => [fn (Issue $issue, User $actor) => app(CommentOnIssue::class)->handle($issue, $actor, 'A note')],
        ];
    }

    #[DataProvider('actions')]
    public function test_each_action_refuses_a_user_of_another_organization(callable $action): void
    {
        $stranger = User::factory()->create();

        try {
            $action($this->issue, $stranger);
            $this->fail('The action accepted a user of another organization.');
        } catch (AuthorizationException) {
            $this->assertSame(0, $this->issue->activity()->count());
            $this->assertSame(IssueStatus::Unresolved, $this->issue->fresh()->status);
        }
    }
}
