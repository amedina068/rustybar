<?php

namespace App\Console\Commands;

use App\Compat\CompatBurstException;
use App\Compat\Sdk;
use Illuminate\Console\Command;

/**
 * The rate-limit scenario: COMPAT_BURST reports, one each 0.5 s, in one
 * process. run.sh starts it with the DSN or the token of a rate-limited key.
 */
class CompatBurstCommand extends Command
{
    protected $signature = 'compat:burst';

    protected $description = 'Report exceptions to a rate-limited key';

    public function handle(): int
    {
        $count = (int) (getenv('COMPAT_BURST') ?: 6);
        for ($i = 1; $i <= $count; $i++) {
            report(new CompatBurstException("compat burst {$i}"));
            Sdk::flush();
            usleep(500_000);
        }
        $this->line("burst: sent {$count} exceptions");

        return self::SUCCESS;
    }
}
