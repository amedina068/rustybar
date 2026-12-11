<?php

namespace App\Console\Commands;

use App\Actions\Issues\RecordsIssueActivity;
use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Enums\IssueStatus;
use App\Models\Issue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Opens the muted issues whose mute ended. The scheduler runs it each
 * minute.
 */
class UnmuteIssuesCommand extends Command
{
    use RecordsIssueActivity;
    use WritesJsonOutput;

    protected $signature = 'rustybar:issues:unmute {--json : Write one JSON object to stdout}';

    protected $description = 'Unmute the issues whose mute ended';

    public function handle(): int
    {
        $count = 0;

        Issue::query()
            ->where('status', IssueStatus::Muted->value)
            ->whereNotNull('muted_until')
            ->where('muted_until', '<=', now())
            ->orderBy('id')
            ->chunkById(500, function ($issues) use (&$count): void {
                foreach ($issues as $issue) {
                    DB::transaction(function () use ($issue): void {
                        $issue->forceFill(['status' => IssueStatus::Unresolved, 'muted_until' => null])->save();
                        $this->recordActivity($issue, null, 'unmuted');
                    });
                    $count++;
                }
            });

        if (! $this->wantsJson()) {
            $this->components->info("Unmuted {$count} issues.");
        }

        return $this->respond(self::EXIT_OK, ['unmuted' => $count]);
    }
}
