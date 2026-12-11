<?php

namespace App\Compat;

/**
 * The scheduled task of the schedule scenario. routes/console.php runs it
 * each minute, and `php artisan schedule:run` starts it.
 */
final class CompatScheduledTask
{
    public function __invoke(): void
    {
        throw new CompatScheduleException('compat laravel scheduled task failed');
    }
}
