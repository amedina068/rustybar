<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The rustybar jobs. The s6 service rustybar-scheduler runs schedule:work.
Schedule::command('rustybar:prune')->dailyAt('03:15')->withoutOverlapping()->onOneServer();
Schedule::command('rustybar:issues:unmute')->everyMinute()->withoutOverlapping();
