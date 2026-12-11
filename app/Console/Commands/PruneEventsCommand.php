<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deletes the events that are older than the retention of their project,
 * in batches of 5,000. The issues and the hourly counts stay, so the charts
 * and the counters do not change. The scheduler runs it each day.
 */
class PruneEventsCommand extends Command
{
    use WritesJsonOutput;

    public const BATCH = 5000;

    /**
     * Processed signals older than this are also deleted.
     */
    public const SIGNAL_DAYS = 30;

    protected $signature = 'rustybar:prune {--json : Write one JSON object to stdout}';

    protected $description = 'Delete the events that are older than the retention days of each project';

    public function handle(): int
    {
        $projects = [];
        $total = 0;

        Project::query()->orderBy('id')->each(function (Project $project) use (&$projects, &$total): void {
            $cutoff = now()->subDays($project->event_retention_days)->format('Y-m-d H:i:s');
            $deleted = 0;

            do {
                $ids = DB::table('events')
                    ->where('project_id', $project->id)
                    ->where('received_at', '<', $cutoff)
                    ->orderBy('id')
                    ->limit(self::BATCH)
                    ->pluck('id')
                    ->all();

                if ($ids === []) {
                    break;
                }

                DB::transaction(function () use ($ids): void {
                    DB::table('event_tags')->whereIn('event_id', $ids)->delete();
                    DB::table('events')->whereIn('id', $ids)->delete();
                });

                $deleted += count($ids);
            } while (count($ids) === self::BATCH);

            if ($deleted > 0) {
                $projects[] = ['id' => $project->id, 'name' => $project->name, 'deleted' => $deleted, 'retention_days' => $project->event_retention_days];
                $total += $deleted;
            }
        });

        $signals = DB::table('issue_signals')
            ->whereNotNull('processed_at')
            ->where('processed_at', '<', now()->subDays(self::SIGNAL_DAYS)->format('Y-m-d H:i:s'))
            ->delete();

        if (! $this->wantsJson()) {
            $this->components->info("Deleted {$total} events and {$signals} processed signals.");
        }

        return $this->respond(self::EXIT_OK, ['deleted_events' => $total, 'deleted_signals' => $signals, 'projects' => $projects]);
    }
}
