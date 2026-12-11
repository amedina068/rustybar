<?php

namespace Tests\Feature\Commands;

use App\Console\Commands\PruneEventsCommand;
use App\Models\Event;
use App\Models\EventTag;
use App\Models\Issue;
use App\Models\IssueHourlyCount;
use App\Models\IssueSignal;
use App\Models\Project;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RunsJsonCommands;
use Tests\TestCase;

class PruneEventsCommandTest extends TestCase
{
    use RefreshDatabase;
    use RunsJsonCommands;

    public function test_it_deletes_the_old_events_of_each_project_and_keeps_the_issues(): void
    {
        $short = Project::factory()->create(['name' => 'Short']);
        $short->forceFill(['event_retention_days' => 7])->save();
        $long = Project::factory()->create(['name' => 'Long']);

        $issue = Issue::factory()->for($short)->create(['times_seen' => 3]);
        $old = Event::factory()->for($issue)->create(['received_at' => now()->subDays(8)]);
        EventTag::factory()->for($old)->create();
        $recent = Event::factory()->for($issue)->create(['received_at' => now()->subDays(6)]);
        IssueHourlyCount::factory()->for($issue)->create(['hour' => now()->subDays(8)->startOfHour(), 'count' => 3]);

        $longIssue = Issue::factory()->for($long)->create();
        $kept = Event::factory()->for($longIssue)->create(['received_at' => now()->subDays(30)]);

        [$exitCode, $json] = $this->runJson('rustybar:prune');

        $this->assertSame(0, $exitCode);
        $this->assertSame(1, $json['data']['deleted_events']);
        $this->assertSame([['id' => $short->id, 'name' => 'Short', 'deleted' => 1, 'retention_days' => 7]], $json['data']['projects']);
        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertModelExists($kept);
        $this->assertSame(0, DB::table('event_tags')->where('event_id', $old->id)->count());
        $this->assertModelExists($issue);
        $this->assertSame(3, $issue->fresh()->times_seen);
        $this->assertSame(1, IssueHourlyCount::query()->count());
    }

    public function test_it_deletes_in_batches(): void
    {
        $project = Project::factory()->create();
        $project->forceFill(['event_retention_days' => 1])->save();
        $issue = Issue::factory()->for($project)->create();
        $template = Event::factory()->for($issue)->make()->getAttributes();
        $rows = [];

        for ($i = 0; $i < PruneEventsCommand::BATCH + 10; $i++) {
            $rows[] = array_merge(array_diff_key($template, ['payload' => true]), ['event_id' => sprintf('00000000-0000-4000-8000-%012d', $i), 'received_at' => now()->subDays(2)->format('Y-m-d H:i:s')]);
        }

        // The command never reads the payload, so a short text is enough.
        foreach (array_chunk($rows, 500) as $chunk) {
            Event::query()->insert(array_map(fn (array $row): array => ['payload' => 'x'] + $row, $chunk));
        }

        [, $json] = $this->runJson('rustybar:prune');

        $this->assertSame(PruneEventsCommand::BATCH + 10, $json['data']['deleted_events']);
        $this->assertSame(0, Event::query()->count());
    }

    public function test_it_deletes_old_processed_signals_only(): void
    {
        $issue = Issue::factory()->create();
        $oldProcessed = IssueSignal::factory()->for($issue)->create(['processed_at' => now()->subDays(31)]);
        $oldWaiting = IssueSignal::factory()->for($issue)->create(['processed_at' => null]);
        $recent = IssueSignal::factory()->for($issue)->create(['processed_at' => now()->subDay()]);

        [, $json] = $this->runJson('rustybar:prune');

        $this->assertSame(1, $json['data']['deleted_signals']);
        $this->assertModelMissing($oldProcessed);
        $this->assertModelExists($oldWaiting);
        $this->assertModelExists($recent);
    }

    public function test_the_scheduler_runs_the_jobs(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command);

        $this->assertTrue($commands->contains(fn (string $command) => str_contains($command, 'rustybar:prune')));
        $this->assertTrue($commands->contains(fn (string $command) => str_contains($command, 'rustybar:issues:unmute')));
    }
}
