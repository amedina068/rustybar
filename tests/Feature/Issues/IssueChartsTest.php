<?php

namespace Tests\Feature\Issues;

use App\Models\Issue;
use App\Models\IssueHourlyCount;
use App\Support\IssueCharts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class IssueChartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sparkline_has_24_hours_with_the_current_hour_last(): void
    {
        Carbon::setTestNow('2026-12-11 10:30:00');
        $issue = Issue::factory()->create();
        $other = Issue::factory()->create();
        IssueHourlyCount::factory()->for($issue)->create(['hour' => '2026-12-11 10:00:00', 'count' => 7]);
        IssueHourlyCount::factory()->for($issue)->create(['hour' => '2026-12-10 11:00:00', 'count' => 2]);
        IssueHourlyCount::factory()->for($issue)->create(['hour' => '2026-12-10 10:00:00', 'count' => 99]);

        $lines = IssueCharts::sparklines([$issue->id, $other->id]);

        $this->assertCount(24, $lines[$issue->id]);
        $this->assertSame(7, $lines[$issue->id][23]);
        $this->assertSame(2, $lines[$issue->id][0]);
        $this->assertSame(9, array_sum($lines[$issue->id]));
        $this->assertSame(array_fill(0, 24, 0), $lines[$other->id]);
        $this->assertSame([], IssueCharts::sparklines([]));
    }

    public function test_the_issue_chart_has_hours_and_days(): void
    {
        Carbon::setTestNow('2026-12-11 10:30:00');
        $issue = Issue::factory()->create();
        IssueHourlyCount::factory()->for($issue)->create(['hour' => '2026-12-11 10:00:00', 'count' => 3]);
        IssueHourlyCount::factory()->for($issue)->create(['hour' => '2026-12-11 02:00:00', 'count' => 4]);
        IssueHourlyCount::factory()->for($issue)->create(['hour' => '2026-11-28 05:00:00', 'count' => 5]);
        IssueHourlyCount::factory()->for($issue)->create(['hour' => '2026-11-27 23:00:00', 'count' => 50]);

        $chart = IssueCharts::forIssue($issue->id);

        $this->assertCount(24, $chart['hours']);
        $this->assertSame(['time' => '2026-12-11T10:00:00Z', 'count' => 3], $chart['hours'][23]);
        $this->assertSame(['time' => '2026-12-10T11:00:00Z', 'count' => 0], $chart['hours'][0]);
        $this->assertCount(14, $chart['days']);
        $this->assertSame(['time' => '2026-11-28', 'count' => 5], $chart['days'][0]);
        $this->assertSame(['time' => '2026-12-11', 'count' => 7], $chart['days'][13]);
    }
}
