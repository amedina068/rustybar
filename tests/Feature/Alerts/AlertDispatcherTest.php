<?php

namespace Tests\Feature\Alerts;

use App\Alerts\WebhookSignature;
use App\Alerts\WebhookUrl;
use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Enums\SignalKind;
use App\Jobs\SendAlertNotification;
use App\Mail\AlertMail;
use App\Models\AlertRule;
use App\Models\Event;
use App\Models\Issue;
use App\Models\IssueSignal;
use App\Models\NotificationChannel;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\RunsJsonCommands;
use Tests\TestCase;

class AlertDispatcherTest extends TestCase
{
    use RefreshDatabase;
    use RunsJsonCommands;

    private Project $project;

    private NotificationChannel $email;

    private NotificationChannel $webhook;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        WebhookUrl::resolveUsing(fn (): string => '93.184.215.14');

        $this->project = Project::factory()->create(['name' => 'Checkout']);
        $this->email = NotificationChannel::factory()->for($this->project->organization)->create(['config' => ['address' => 'oncall@example.com']]);
        $this->webhook = NotificationChannel::factory()->for($this->project->organization)->create([
            'type' => NotificationChannel::TYPE_WEBHOOK,
            'config' => ['url' => 'https://hooks.example.com/rustybar', 'secret' => 'whsec_test'],
        ]);
    }

    protected function tearDown(): void
    {
        WebhookUrl::resolveUsing(null);

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<NotificationChannel>  $channels
     */
    private function rule(array $attributes, array $channels): AlertRule
    {
        $rule = AlertRule::factory()->for($this->project)->create($attributes + ['trigger' => SignalKind::NewIssue]);
        $rule->channels()->sync(array_map(fn (NotificationChannel $channel): int => $channel->id, $channels));

        return $rule;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function signal(Issue $issue, array $attributes = []): IssueSignal
    {
        return IssueSignal::factory()->for($issue)->create($attributes + ['project_id' => $issue->project_id]);
    }

    public function test_a_new_issue_sends_to_each_channel_once_and_marks_the_signal(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response('ok')]);
        $this->rule(['name' => 'All'], [$this->email, $this->webhook]);
        $this->rule(['name' => 'Email too'], [$this->email]);
        $issue = Issue::factory()->for($this->project)->create(['title' => 'RuntimeException: boom']);
        $event = Event::factory()->for($issue)->create(['environment' => 'production', 'release' => '1.2.0']);
        $signal = $this->signal($issue, ['event_id' => $event->event_id]);

        [$exitCode, $json] = $this->runJson('rustybar:alerts:dispatch');

        $this->assertSame(0, $exitCode);
        $this->assertSame(['signals' => 1, 'notifications' => 2, 'skipped' => 0, 'failed' => 0], $json['data']);
        $this->assertNotNull($signal->fresh()->processed_at);
        $this->assertSame(1, $signal->fresh()->attempts);

        Mail::assertSent(AlertMail::class, 1);
        Mail::assertSent(AlertMail::class, fn (AlertMail $mail) => $mail->hasTo('oncall@example.com')
            && str_contains($mail->envelope()->subject, 'New issue in Checkout'));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($issue, $event): bool {
            $body = json_decode($request->body(), true);

            return $request->header('X-Rustybar-Event')[0] === 'issue.new'
                && WebhookSignature::verify($request->header('X-Rustybar-Signature')[0], $request->header('X-Rustybar-Timestamp')[0], $request->body(), 'whsec_test')
                && $body['issue']['id'] === $issue->id
                && $body['event']['event_id'] === $event->event_id
                && $body['event']['environment'] === 'production'
                && $body['event']['release'] === '1.2.0'
                && str_ends_with($body['issue']['url'], "/projects/{$issue->project_id}/issues/{$issue->id}");
        });

        // A second run finds nothing.
        [, $json] = $this->runJson('rustybar:alerts:dispatch');
        $this->assertSame(0, $json['data']['signals']);
    }

    public function test_a_rule_matches_only_its_trigger(): void
    {
        Bus::fake();
        $this->rule(['trigger' => SignalKind::Regression], [$this->email]);
        $issue = Issue::factory()->for($this->project)->create();
        $this->signal($issue, ['kind' => SignalKind::NewIssue]);
        $regression = $this->signal($issue, ['kind' => SignalKind::Regression]);

        $this->artisan('rustybar:alerts:dispatch')->assertSuccessful();

        Bus::assertDispatchedTimes(SendAlertNotification::class, 1);
        Bus::assertDispatched(SendAlertNotification::class, fn (SendAlertNotification $job) => $job->message['type'] === 'issue.regression');
        $this->assertSame(0, IssueSignal::query()->whereNull('processed_at')->count());
        $this->assertNotNull($regression->fresh()->processed_at);
    }

    public function test_the_environment_and_level_filters(): void
    {
        Bus::fake();
        $this->rule(['environment' => 'production', 'min_level' => Level::Error], [$this->email]);
        $warning = Issue::factory()->for($this->project)->create(['level' => Level::Warning]);
        $fatal = Issue::factory()->for($this->project)->create(['level' => Level::Fatal]);
        $stagingEvent = Event::factory()->for($fatal)->create(['environment' => 'staging']);
        $productionEvent = Event::factory()->for($fatal)->create(['environment' => 'production']);
        $warningEvent = Event::factory()->for($warning)->create(['environment' => 'production']);

        $this->signal($warning, ['event_id' => $warningEvent->event_id]);
        $this->signal($fatal, ['event_id' => $stagingEvent->event_id]);
        $this->signal($fatal, ['event_id' => $productionEvent->event_id]);

        [, $json] = $this->runJson('rustybar:alerts:dispatch');

        $this->assertSame(['signals' => 3, 'notifications' => 1, 'skipped' => 2, 'failed' => 0], $json['data']);
        Bus::assertDispatched(SendAlertNotification::class, fn (SendAlertNotification $job) => $job->message['event']['event_id'] === $productionEvent->event_id);
    }

    public function test_a_muted_issue_sends_nothing(): void
    {
        Bus::fake();
        $this->rule([], [$this->email]);
        $issue = Issue::factory()->for($this->project)->muted()->create();
        $signal = $this->signal($issue);

        $this->artisan('rustybar:alerts:dispatch')->assertSuccessful();

        Bus::assertNotDispatched(SendAlertNotification::class);
        $this->assertNotNull($signal->fresh()->processed_at);
    }

    public function test_inactive_rules_and_channels_send_nothing(): void
    {
        Bus::fake();
        $this->rule(['is_active' => false], [$this->email]);
        $this->webhook->forceFill(['is_active' => false])->save();
        $this->rule([], [$this->webhook]);
        $this->signal(Issue::factory()->for($this->project)->create());

        $this->artisan('rustybar:alerts:dispatch')->assertSuccessful();

        Bus::assertNotDispatched(SendAlertNotification::class);
    }

    public function test_a_threshold_signal_uses_its_rule_and_the_cooldown(): void
    {
        Bus::fake();
        $rule = $this->rule(['trigger' => SignalKind::Threshold, 'threshold_count' => 100, 'threshold_window_minutes' => 60, 'cooldown_minutes' => 30], [$this->email]);
        $other = $this->rule(['trigger' => SignalKind::Threshold, 'threshold_count' => 5, 'threshold_window_minutes' => 5], [$this->webhook]);
        $issue = Issue::factory()->for($this->project)->create();

        $this->signal($issue, ['kind' => SignalKind::Threshold, 'alert_rule_id' => $rule->id, 'data' => ['count' => 120, 'window_minutes' => 60]]);
        $this->artisan('rustybar:alerts:dispatch')->assertSuccessful();

        Bus::assertDispatchedTimes(SendAlertNotification::class, 1);
        Bus::assertDispatched(SendAlertNotification::class, fn (SendAlertNotification $job) => $job->channelId === $this->email->id
            && $job->message['data'] === ['count' => 120, 'window_minutes' => 60]);
        $this->assertNotNull($rule->fresh()->last_fired_at);
        $this->assertNull($other->fresh()->last_fired_at);

        // The cooldown stops a second alert of the same rule.
        $this->signal($issue, ['kind' => SignalKind::Threshold, 'alert_rule_id' => $rule->id, 'data' => ['count' => 130, 'window_minutes' => 60]]);
        $this->artisan('rustybar:alerts:dispatch')->assertSuccessful();
        Bus::assertDispatchedTimes(SendAlertNotification::class, 1);

        $this->travel(31)->minutes();
        $this->signal($issue, ['kind' => SignalKind::Threshold, 'alert_rule_id' => $rule->id, 'data' => ['count' => 140, 'window_minutes' => 60]]);
        $this->artisan('rustybar:alerts:dispatch')->assertSuccessful();
        Bus::assertDispatchedTimes(SendAlertNotification::class, 2);
    }

    public function test_the_slack_and_discord_messages(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $slack = NotificationChannel::factory()->for($this->project->organization)->create(['type' => 'slack', 'config' => ['url' => 'https://hooks.slack.com/services/T/B/x']]);
        $discord = NotificationChannel::factory()->for($this->project->organization)->create(['type' => 'discord', 'config' => ['url' => 'https://discord.com/api/webhooks/1/x']]);
        $this->rule(['trigger' => SignalKind::Regression, 'name' => 'Regressions'], [$slack, $discord]);
        $issue = Issue::factory()->for($this->project)->create(['title' => 'TypeError: x is undefined', 'level' => Level::Error]);
        $this->signal($issue, ['kind' => SignalKind::Regression]);

        $this->artisan('rustybar:alerts:dispatch')->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->url() === 'https://hooks.slack.com/services/T/B/x'
            && str_contains($request['text'], 'Regression in Checkout')
            && str_contains($request['blocks'][0]['text']['text'], 'TypeError: x is undefined'));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.com/api/webhooks/1/x'
            && $request['content'] === 'Regression in Checkout'
            && $request['embeds'][0]['title'] === 'TypeError: x is undefined'
            && $request['allowed_mentions'] === ['parse' => []]);
    }

    public function test_a_failed_send_keeps_the_error_on_the_channel(): void
    {
        Http::fake(['*' => Http::response('gone', 410)]);
        $this->rule([], [$this->webhook]);
        $this->signal(Issue::factory()->for($this->project)->create());

        // The sync queue runs the job at once. The job throws, so the queue
        // can try again. The signal is still processed.
        try {
            $this->artisan('rustybar:alerts:dispatch');
        } catch (\Throwable) {
            // The sync queue rethrows the exception of the job.
        }

        $this->assertStringContainsString('410', (string) $this->webhook->fresh()->last_error);
    }

    public function test_a_signal_that_fails_five_times_stops(): void
    {
        $this->rule([], [$this->email]);
        $issue = Issue::factory()->for($this->project)->create();
        $signal = $this->signal($issue);
        // A broken kind value makes each pass fail for this signal.
        DB::table('issue_signals')->where('id', $signal->id)->update(['kind' => 'unknown_kind']);

        for ($i = 1; $i <= 5; $i++) {
            $this->artisan('rustybar:alerts:dispatch')->assertSuccessful();
            $this->assertSame($i, $signal->fresh()->attempts);
        }

        $this->assertNotNull($signal->fresh()->processed_at);
    }

    public function test_the_loop_option_stops_at_the_max_time(): void
    {
        $this->signal(Issue::factory()->for($this->project)->create());

        $start = microtime(true);
        [$exitCode, $json] = $this->runJson('rustybar:alerts:dispatch', ['--loop' => true, '--max-time' => 1, '--sleep' => 0.2]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(1, $json['data']['signals']);
        $this->assertLessThan(3, microtime(true) - $start);
    }

    public function test_unmute_opens_the_issues_whose_mute_ended(): void
    {
        $ended = Issue::factory()->for($this->project)->create(['status' => IssueStatus::Muted, 'muted_until' => now()->subMinute()]);
        $later = Issue::factory()->for($this->project)->create(['status' => IssueStatus::Muted, 'muted_until' => now()->addHour()]);
        $forever = Issue::factory()->for($this->project)->muted()->create();

        [, $json] = $this->runJson('rustybar:issues:unmute');

        $this->assertSame(1, $json['data']['unmuted']);
        $this->assertSame(IssueStatus::Unresolved, $ended->fresh()->status);
        $this->assertNull($ended->fresh()->muted_until);
        $this->assertSame('unmuted', $ended->activity()->sole()->type);
        $this->assertSame(IssueStatus::Muted, $later->fresh()->status);
        $this->assertSame(IssueStatus::Muted, $forever->fresh()->status);
    }
}
