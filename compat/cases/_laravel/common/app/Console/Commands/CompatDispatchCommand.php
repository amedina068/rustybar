<?php

namespace App\Console\Commands;

use App\Jobs\CompatJob;
use Illuminate\Console\Command;

/**
 * Puts one CompatJob on the queue for the queue scenario.
 */
class CompatDispatchCommand extends Command
{
    protected $signature = 'compat:dispatch';

    protected $description = 'Dispatch the job of the queue scenario';

    public function handle(): int
    {
        CompatJob::dispatch();

        return self::SUCCESS;
    }
}
