<?php

namespace App\Jobs;

use App\Compat\CompatJobException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The queue scenario. The job fails on its first and only try.
 */
class CompatJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        throw new CompatJobException('compat laravel queue job failed');
    }
}
