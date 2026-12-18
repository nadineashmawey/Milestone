<?php

use App\Services\SystemHealth;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('teams:lock')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('academic:remind')->hourly()->withoutOverlapping();
Schedule::command('academic:refresh-risk')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('tasks:overdue')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('db:backup')->dailyAt('02:00')->withoutOverlapping();

// The Admin's System page reads this to show that scheduled jobs run (NFR-49).
Schedule::call(fn () => Cache::forever(SystemHealth::HEARTBEAT, now()->toIso8601String()))->everyMinute()->name('scheduler-heartbeat');
