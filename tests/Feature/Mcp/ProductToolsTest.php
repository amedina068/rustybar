<?php

namespace Tests\Feature\Mcp;

use App\Actions\Issues\AssignIssue;
use App\Actions\Issues\CommentOnIssue;
use App\Actions\Issues\MuteIssue;
use App\Actions\Issues\ResolveIssue;
use App\Actions\Issues\UnresolveIssue;
use App\Enums\IssueStatus;
use App\Mcp\Servers\RustybarServer;
use App\Mcp\Tools\AssignIssueTool;
use App\Mcp\Tools\CommentIssueTool;
use App\Mcp\Tools\GetEventTool;
use App\Mcp\Tools\GetIssueTool;
use App\Mcp\Tools\ListEventsTool;
use App\Mcp\Tools\ListIssuesTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ListReleasesTool;
use App\Mcp\Tools\MuteIssueTool;
use App\Mcp\Tools\ResolveIssueTool;
use App\Mcp\Tools\UnresolveIssueTool;
use App\Models\Event;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Release;
use App\Models\User;
use App\Support\TokenAbilities;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;
use Tests\Concerns\CreatesOwner;
use Tests\TestCase;

/**
 * The product MCP server at `/mcp`.
 *
 * The write tools call the shared issue actions of the app stream, and
 * list-issues and get-issue call IssueSearch and IssueDetail. Until the app
 * stream merges, these tests use Mockery doubles of those classes. The static
 * classes need alias doubles, so those tests run in a separate process.
 */
class ProductToolsTest extends TestCase
{
    use CreatesOwner, RefreshDatabase;

    /**
     * The wire name, the ability and the annotations of each tool.
     */
    private const TOOLS = [
        'list-projects' => [TokenAbilities::PROJECTS_READ, true],
        'list-issues' => [TokenAbilities::ISSUES_READ, true],
        'get-issue' => [TokenAbilities::ISSUES_READ, true],
        'list-events' => [TokenAbilities::ISSUES_READ, true],
        'get-event' => [TokenAbilities::ISSUES_READ, true],
        'resolve-issue' => [TokenAbilities::ISSUES_WRITE, false],
        'unresolve-issue' => [TokenAbilities::ISSUES_WRITE, false],
        'mute-issue' => [TokenAbilities::ISSUES_WRITE, false],
        'assign-issue' => [TokenAbilities::ISSUES_WRITE, false],
        'comment-issue' => [TokenAbilities::ISSUES_WRITE, false],
        'list-releases' => [TokenAbilities::RELEASES_READ, true],
    ];

    private User $owner;

    private Project $project;

    private Issue $issue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createOwner();
        $this->project = $this->firstProject();
        $this->issue = Issue::factory()->create(['project_id' => $this->project->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(TestResponse $response): array
    {
        $raw = (fn () => $this->response->toArray())->call($response);

        return json_decode($raw['result']['content'][0]['text'], true);
    }

    /**
     * True for a tool error, and for a JSON-RPC error (a tool that the token
     * cannot see does not exist for that token).
     */
    private function isError(TestResponse $response): bool
    {
        $raw = (fn () => $this->response->toArray())->call($response);

        return isset($raw['error']) || (bool) ($raw['result']['isError'] ?? false);
    }

    private function actingWith(array $abilities = ['*']): User
    {
        $token = $this->owner->createToken('agent', $abilities)->accessToken;

        return $this->owner->withAccessToken($token);
    }

    public function test_the_tool_list_abilities_and_annotations_are_the_contract(): void
    {
        $tools = (new ReflectionClass(RustybarServer::class))->getProperty('tools')->getDefaultValue();
        $names = [];

        foreach ($tools as $class) {
            $tool = app($class);
            $names[] = $tool->name();
            [$ability, $readOnly] = self::TOOLS[$tool->name()];
            $annotations = $tool->annotations();

            $this->assertSame($ability, $tool->ability(), $tool->name());
            $this->assertSame($readOnly, $annotations['readOnlyHint'] ?? null, "{$tool->name()} readOnlyHint");
            $this->assertFalse($annotations['destructiveHint'] ?? null, "{$tool->name()} destructiveHint");
        }

        $this->assertSame(array_keys(self::TOOLS), $names);
    }

    public function test_the_issue_tools_tell_the_agent_to_read_the_in_app_frames_first(): void
    {
        foreach ([GetIssueTool::class, GetEventTool::class] as $class) {
            $description = app($class)->description();

            $this->assertStringContainsString('code_locations', $description);
            $this->assertStringContainsString('in-app', $description);
            $this->assertStringContainsString('line', $description);
        }

        $this->assertStringContainsString('code_locations', RustybarServer::INSTRUCTIONS);
    }

    public function test_a_read_token_sees_only_the_read_tools_and_cannot_call_a_write_tool(): void
    {
        $user = $this->actingWith([TokenAbilities::ISSUES_READ]);

        RustybarServer::actingAs($user)->tools()
            ->assertRegistered([ListIssuesTool::class, GetIssueTool::class])
            ->assertNotRegistered([ResolveIssueTool::class, ListProjectsTool::class, ListReleasesTool::class]);

        $response = RustybarServer::actingAs($user)->tool(ResolveIssueTool::class, ['issue_id' => $this->issue->id]);
        $this->assertTrue($this->isError($response));
    }

    public function test_list_projects_returns_only_the_projects_of_the_organizations_of_the_user(): void
    {
        $other = Organization::query()->create(['name' => 'Other', 'slug' => 'other']);
        Project::factory()->create(['organization_id' => $other->id, 'name' => 'Hidden']);

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(ListProjectsTool::class));

        $this->assertSame(['Shop'], array_column($data['projects'], 'name'));
        $this->assertSame('shop', $data['projects'][0]['slug']);
        $this->assertArrayHasKey('dsn', $data['projects'][0]);
        $this->assertSame('http://localhost:8080/api/1/', $data['projects'][0]['rollbar']['endpoint']);
        $this->assertSame('http://localhost:8080/api/1/item/', $data['projects'][0]['rollbar']['item_url']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_list_issues_passes_the_filters_to_issue_search(): void
    {
        $search = Mockery::mock('alias:App\Queries\IssueSearch');
        $search->shouldReceive('make')
            ->once()
            ->with(Mockery::on(fn (Project $project) => $project->is($this->project)), ['status' => 'unresolved', 'level' => 'error', 'query' => 'Invoice', 'sort' => 'last_seen'])
            ->andReturn(Issue::query()->where('project_id', $this->project->id));

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(ListIssuesTool::class, [
            'project' => 'shop',
            'status' => 'unresolved',
            'level' => 'error',
            'query' => 'Invoice',
            'sort' => 'last_seen',
        ]));

        $this->assertSame([$this->issue->id], array_column($data['issues'], 'id'));
        $this->assertSame($this->issue->title, $data['issues'][0]['title']);
        $this->assertFalse($data['has_more']);
    }

    public function test_list_issues_refuses_a_project_of_another_organization(): void
    {
        $other = Project::factory()->create(['organization_id' => Organization::query()->create(['name' => 'Other', 'slug' => 'other'])->id]);

        $response = RustybarServer::actingAs($this->actingWith())->tool(ListIssuesTool::class, ['project' => (string) $other->id]);

        $this->assertTrue($this->isError($response));
        $response->assertSee('project_not_found');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_get_issue_returns_the_issue_detail_and_the_in_app_code_locations_first(): void
    {
        $event = Event::factory()->fixture('php-laravel-queue-job')->create(['issue_id' => $this->issue->id, 'project_id' => $this->project->id]);

        $detail = Mockery::mock('alias:App\Support\IssueDetail');
        $detail->shouldReceive('for')
            ->once()
            ->with(Mockery::on(fn (Issue $issue) => $issue->is($this->issue)), Mockery::on(fn (?Event $given) => $given?->is($event)))
            ->andReturn(['issue' => ['id' => $this->issue->id], 'frames' => [], 'breadcrumbs' => [], 'tags' => [], 'laravel' => ['job' => 'App\\Jobs\\SendInvoiceEmail']]);

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(GetIssueTool::class, ['issue_id' => $this->issue->id]));

        $this->assertSame(['code_locations', 'issue', 'frames', 'breadcrumbs', 'tags', 'laravel'], array_slice(array_keys($data), 0, 6));
        $this->assertSame(
            [['filename' => '/app/Services/InvoiceMailer.php', 'lineno' => 27, 'function' => 'App\\Services\\InvoiceMailer::send'],
                ['filename' => '/app/Jobs/SendInvoiceEmail.php', 'lineno' => 38, 'function' => 'App\\Jobs\\SendInvoiceEmail::handle']],
            array_map(fn (array $frame): array => array_intersect_key($frame, array_flip(['filename', 'lineno', 'function'])), $data['code_locations']),
        );
        $this->assertSame('App\\Jobs\\SendInvoiceEmail', $data['laravel']['job']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_get_event_returns_the_issue_detail_of_that_event(): void
    {
        $older = Event::factory()->fixture('php-laravel-queue-job')->create(['issue_id' => $this->issue->id, 'project_id' => $this->project->id]);
        Event::factory()->create(['issue_id' => $this->issue->id, 'project_id' => $this->project->id]);

        $detail = Mockery::mock('alias:App\Support\IssueDetail');
        $detail->shouldReceive('for')
            ->once()
            ->with(Mockery::on(fn (Issue $issue) => $issue->is($this->issue)), Mockery::on(fn (Event $given) => $given->is($older)))
            ->andReturn(['issue' => ['id' => $this->issue->id], 'event' => ['event_id' => $older->event_id]]);

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(GetEventTool::class, ['event_id' => $older->event_id]));

        $this->assertSame($older->event_id, $data['event']['event_id']);
        $this->assertSame('/app/Services/InvoiceMailer.php', $data['code_locations'][0]['filename']);
    }

    public function test_list_events_returns_the_newest_events_of_an_issue(): void
    {
        $first = Event::factory()->create(['issue_id' => $this->issue->id, 'project_id' => $this->project->id, 'received_at' => now()->subHour()]);
        $second = Event::factory()->create(['issue_id' => $this->issue->id, 'project_id' => $this->project->id, 'received_at' => now()]);

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(ListEventsTool::class, ['issue_id' => $this->issue->id]));

        $this->assertSame([$second->event_id, $first->event_id], array_column($data['events'], 'event_id'));
        $this->assertSame(['event_id', 'received_at', 'occurred_at', 'environment', 'release', 'level', 'platform', 'user_id', 'message'], array_keys($data['events'][0]));
    }

    public function test_resolve_issue_calls_the_shared_action(): void
    {
        $action = Mockery::mock(ResolveIssue::class);
        $action->shouldReceive('handle')
            ->once()
            ->with(Mockery::on(fn (Issue $issue) => $issue->is($this->issue)), Mockery::on(fn (User $actor) => $actor->is($this->owner)), '2026.12.2')
            ->andReturnUsing(fn (Issue $issue) => tap($issue)->forceFill(['status' => IssueStatus::Resolved, 'resolved_in_release' => '2026.12.2']));
        $this->app->instance(ResolveIssue::class, $action);

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(ResolveIssueTool::class, ['issue_id' => $this->issue->id, 'in_release' => '2026.12.2']));

        $this->assertSame('resolved', $data['issue']['status']);
        $this->assertSame('2026.12.2', $data['issue']['resolved_in_release']);
    }

    public function test_unresolve_issue_calls_the_shared_action(): void
    {
        $action = Mockery::mock(UnresolveIssue::class);
        $action->shouldReceive('handle')->once()->with(Mockery::type(Issue::class), Mockery::type(User::class))->andReturnArg(0);
        $this->app->instance(UnresolveIssue::class, $action);

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(UnresolveIssueTool::class, ['issue_id' => $this->issue->id]));

        $this->assertSame($this->issue->id, $data['issue']['id']);
    }

    public function test_mute_issue_passes_the_end_time(): void
    {
        $this->freezeTime();
        $action = Mockery::mock(MuteIssue::class);
        $action->shouldReceive('handle')
            ->twice()
            ->with(Mockery::type(Issue::class), Mockery::type(User::class), Mockery::on(fn (?CarbonInterface $until) => $until === null || $until->equalTo(now()->addHours(6))))
            ->andReturnArg(0);
        $this->app->instance(MuteIssue::class, $action);

        $this->payload(RustybarServer::actingAs($this->actingWith())->tool(MuteIssueTool::class, ['issue_id' => $this->issue->id, 'for_hours' => 6]));
        $this->payload(RustybarServer::actingAs($this->actingWith())->tool(MuteIssueTool::class, ['issue_id' => $this->issue->id]));
    }

    public function test_assign_issue_finds_a_member_of_the_organization_and_can_unassign(): void
    {
        $member = User::factory()->create(['email' => 'dev@example.com']);
        $this->project->organization->users()->attach($member->id, ['role' => Organization::ROLE_MEMBER]);
        $outsider = User::factory()->create(['email' => 'outsider@example.com']);

        $action = Mockery::mock(AssignIssue::class);
        $action->shouldReceive('handle')
            ->twice()
            ->with(Mockery::type(Issue::class), Mockery::type(User::class), Mockery::on(fn (?User $assignee) => $assignee === null || $assignee->is($member)))
            ->andReturnArg(0);
        $this->app->instance(AssignIssue::class, $action);

        $this->payload(RustybarServer::actingAs($this->actingWith())->tool(AssignIssueTool::class, ['issue_id' => $this->issue->id, 'assignee_email' => 'dev@example.com']));
        $this->payload(RustybarServer::actingAs($this->actingWith())->tool(AssignIssueTool::class, ['issue_id' => $this->issue->id, 'assignee_email' => null]));

        $response = RustybarServer::actingAs($this->actingWith())->tool(AssignIssueTool::class, ['issue_id' => $this->issue->id, 'assignee_email' => $outsider->email]);
        $this->assertTrue($this->isError($response));
        $response->assertSee('assignee_not_member');
    }

    public function test_comment_issue_calls_the_shared_action(): void
    {
        $action = Mockery::mock(CommentOnIssue::class);
        $action->shouldReceive('handle')
            ->once()
            ->with(Mockery::type(Issue::class), Mockery::type(User::class), 'The fix is in PR 42.')
            ->andReturnUsing(fn (Issue $issue, User $actor, string $body) => IssueComment::query()->create(['issue_id' => $issue->id, 'user_id' => $actor->id, 'body' => $body]));
        $this->app->instance(CommentOnIssue::class, $action);

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(CommentIssueTool::class, ['issue_id' => $this->issue->id, 'body' => 'The fix is in PR 42.']));

        $this->assertSame('The fix is in PR 42.', $data['comment']['body']);
        $this->assertSame('owner@example.com', $data['comment']['user']['email']);
    }

    public function test_a_write_tool_refuses_an_issue_of_another_organization(): void
    {
        $hidden = Issue::factory()->create();
        $this->app->instance(ResolveIssue::class, Mockery::mock(ResolveIssue::class)->shouldNotReceive('handle')->getMock());

        $response = RustybarServer::actingAs($this->actingWith())->tool(ResolveIssueTool::class, ['issue_id' => $hidden->id]);

        $this->assertTrue($this->isError($response));
        $response->assertSee('issue_not_found');
    }

    public function test_list_releases_counts_the_new_issues_of_each_release(): void
    {
        Release::query()->create(['project_id' => $this->project->id, 'version' => '2026.12.1', 'released_at' => now()->subDay()]);
        Release::query()->create(['project_id' => $this->project->id, 'version' => '2026.12.2']);

        $data = $this->payload(RustybarServer::actingAs($this->actingWith())->tool(ListReleasesTool::class, ['project' => 'shop']));

        $this->assertSame(['2026.12.2', '2026.12.1'], array_column($data['releases'], 'version'));
        $this->assertSame(1, $data['releases'][1]['new_issues']);
    }
}
