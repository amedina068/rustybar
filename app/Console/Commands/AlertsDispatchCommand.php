<?php

namespace App\Console\Commands;

use App\Alerts\AlertDispatcher;
use App\Console\Commands\Concerns\WritesJsonOutput;
use Illuminate\Console\Command;

/**
 * Sends the alerts of the new issue signals. The Docker image runs it as
 * the s6 service rustybar-alerts with --loop.
 */
class AlertsDispatchCommand extends Command
{
    use WritesJsonOutput;

    protected $signature = 'rustybar:alerts:dispatch
        {--loop : Run again and again until --max-time}
        {--sleep=2 : The seconds to wait when no signal waits (with --loop)}
        {--max-time=3600 : Stop the loop after this many seconds, so s6 starts a new process}
        {--limit=500 : The maximum signals for each pass}
        {--json : Write one JSON object to stdout}';

    protected $description = 'Match the new issue signals to the alert rules and queue the notifications';

    public function handle(AlertDispatcher $dispatcher): int
    {
        $limit = max(1, (int) $this->option('limit'));

        if (! $this->option('loop')) {
            $result = $dispatcher->run($limit);

            if (! $this->wantsJson()) {
                $this->components->info("Read {$result['signals']} signals. Queued {$result['notifications']} notifications.");
            }

            return $this->respond(self::EXIT_OK, $result);
        }

        $sleep = max(0.1, (float) $this->option('sleep'));
        $stopAt = microtime(true) + max(1, (int) $this->option('max-time'));
        $totals = ['signals' => 0, 'notifications' => 0, 'skipped' => 0, 'failed' => 0];

        while (microtime(true) < $stopAt) {
            $result = $dispatcher->run($limit);

            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $result[$key];
            }

            // A full batch means that more signals wait.
            if ($result['signals'] < $limit) {
                usleep((int) ($sleep * 1_000_000));
            }
        }

        return $this->respond(self::EXIT_OK, $totals);
    }
}
