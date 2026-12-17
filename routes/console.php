<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('teams:lock')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('academic:remind')->hourly()->withoutOverlapping();
Schedule::command('academic:refresh-risk')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('tasks:overdue')->everyFifteenMinutes()->withoutOverlapping();
