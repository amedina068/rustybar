<?php

namespace Tests\Feature\Agent;

use App\Models\Event;
use App\Models\Issue;
use App\Support\Instance\Heartbeats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesOwner;
use Tests\Concerns\RunsJsonCommands;
use Tests\TestCase;

class StatusCommandTest extends TestCase
{
    use CreatesOwner, RefreshDatabase, RunsJsonCommands;

    private const HEALTHZ = 'http://127.0.0.1:8081/healthz';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function fakeIngest(int $status = 200, array $body = []): void
    {
        Http::fake([self::HEALTHZ => Http::response($body + [
            'status' => $status === 200 ? 'ok' : 'fail',
            'version' => '0.1.0',
            'database' => ['driver' => 'sqlite', 'status' => $status === 200 ? 'ok' : 'fail'],
        ], $status)]);
    }

    public function test_the_status_has_every_field_of_the_contract(): void
    {
        $this->fakeIngest();
        $this->createOwner();
        $issue = Issue::factory()->create(['project_id' => $this->firstProject()->id]);
        Event::factory()->create(['project_id' => $issue->project_id, 'issue_id' => $issue->id, 'received_at' => now()->subMinutes(5)]);
        Event::factory()->create(['project_id' => $issue->project_id, 'issue_id' => $issue->id, 'received_at' => now()->subHours(3)]);

        [$exit, $json] = $this->runJson('rustybar:status');

        $this->assertSame(0, $exit);
        $data = $json['data'];
        $this->assertSame([
            'version', 'app_url', 'environment', 'database', 'ingest', 'queue', 'scheduler', 'storage',
            'mail_driver', 'cache_driver', 'mcp', 'owner_exists', 'projects_count', 'events_last_hour', 'setup_url',
        ], array_keys($data));
        $this->assertSame('http://localhost:8080', $data['app_url']);
        $this->assertSame(config('database.default'), $data['database']['driver']);
        $this->assertTrue($data['database']['connected']);
        $this->assertSame(0, $data['database']['pending_migrations']);
        $this->assertTrue($data['ingest']['reachable']);
        $this->assertSame('ok', $data['ingest']['status']);
        $this->assertSame('0.1.0', $data['ingest']['version']);
        $this->assertSame(self::HEALTHZ, $data['ingest']['url']);
        $this->assertSame('http://localhost:8080/mcp', $data['mcp']['url']);
        $this->assertTrue($data['mcp']['enabled']);
        $this->assertSame('php artisan mcp:start rustybar-admin', $data['mcp']['admin_stdio_command']);
        $this->assertFalse($data['mcp']['admin_http_enabled']);
        $this->assertTrue($data['owner_exists']);
        $this->assertSame(1, $data['projects_count']);
        $this->assertSame(1, $data['events_last_hour']);
        $this->assertNull($data['setup_url']);
        $this->assertSame(['link', 'writable'], array_keys($data['storage']));
    }

    public function test_the_heartbeats_show_in_the_status(): void
    {
        $this->fakeIngest();
        config(['queue.default' => 'database']);

        [, $json] = $this->runJson('rustybar:status');
        $this->assertNull($json['data']['queue']['heartbeat_at']);
        $this->assertFalse($json['data']['queue']['healthy']);
        $this->assertFalse($json['data']['scheduler']['healthy']);

        Heartbeats::beat(Heartbeats::QUEUE);
        Heartbeats::beat(Heartbeats::SCHEDULER);

        [, $json] = $this->runJson('rustybar:status');
        $this->assertSame('queue:work', $json['data']['queue']['worker']);
        $this->assertTrue($json['data']['queue']['healthy']);
        $this->assertNotNull($json['data']['scheduler']['last_run_at']);
        $this->assertTrue($json['data']['scheduler']['healthy']);
    }

    public function test_a_new_instance_shows_the_setup_url(): void
    {
        $this->fakeIngest();

        [, $json] = $this->runJson('rustybar:status');

        $this->assertFalse($json['data']['owner_exists']);
        $this->assertStringStartsWith('http://localhost:8080/setup?token=', $json['data']['setup_url']);
    }

    public function test_an_ingest_that_does_not_answer_is_reported_and_does_not_fail_the_status(): void
    {
        Http::fake([self::HEALTHZ => Http::failedConnection()]);

        [$exit, $json] = $this->runJson('rustybar:status');

        $this->assertSame(0, $exit);
        $this->assertFalse($json['data']['ingest']['reachable']);
        $this->assertSame('unreachable', $json['data']['ingest']['status']);
        $this->assertNotNull($json['data']['ingest']['error']);
    }

    public function test_the_ingest_url_comes_from_the_config(): void
    {
        config(['rustybar.ingest.health_url' => 'http://ingest.example.com:9000/healthz']);
        Http::fake(['http://ingest.example.com:9000/healthz' => Http::response(['status' => 'ok', 'version' => '0.2.0'])]);

        [, $json] = $this->runJson('rustybar:status');

        $this->assertSame('0.2.0', $json['data']['ingest']['version']);
    }

    public function test_an_ingest_that_is_off_is_not_called(): void
    {
        config(['rustybar.ingest.enabled' => false]);

        [, $json] = $this->runJson('rustybar:status');

        $this->assertFalse($json['data']['ingest']['enabled']);
        $this->assertSame('off', $json['data']['ingest']['status']);
        Http::assertNothingSent();
    }

    public function test_the_text_output_has_one_line_for_each_part(): void
    {
        $this->fakeIngest();

        $this->assertSame(0, Artisan::call('rustybar:status'));
        $output = Artisan::output();

        foreach (['Version', 'Database', 'Ingest', 'Queue', 'Scheduler', 'Mail', 'MCP', 'Events in the last hour'] as $label) {
            $this->assertStringContainsString($label, $output);
        }
    }
}
