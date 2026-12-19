<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Daily click analytics rollup & 90-day raw event pruning at 01:15 UTC
Schedule::command('artlink:rollup-clicks --days=2 --prune-days=90')
    ->dailyAt('01:15')
    ->withoutOverlapping();

// Periodic failed_jobs monitoring check every 15 minutes
Schedule::command('artlink:queue-monitor --alert-threshold=25')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Weekly orphan media cleanup (protects in-flight uploads newer than 60m)
Schedule::command('artlink:media-cleanup --min-age-minutes=60')
    ->weeklyOn(0, '03:30')
    ->withoutOverlapping();
