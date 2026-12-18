<?php

use App\Jobs\RefreshGithubEvidence;
use App\Models\GithubRepository;
use App\Services\SystemHealth;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('github:refresh', function () {
    GithubRepository::has('contributors')->whereHas('team.project', fn ($project) => $project->where('status', 'active'))
        ->pluck('id')->each(fn (int $id) => RefreshGithubEvidence::dispatch($id));
})->purpose('Read the commit counts of teams that connected GitHub');

Schedule::command('teams:lock')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('academic:remind')->hourly()->withoutOverlapping();
Schedule::command('academic:refresh-risk')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('tasks:overdue')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('calendar:remind')->everyMinute()->withoutOverlapping();
Schedule::command('github:refresh')->hourly()->withoutOverlapping();
Schedule::command('db:backup')->dailyAt('02:00')->withoutOverlapping();

// The Admin's System page reads this to show that scheduled jobs run (NFR-49).
Schedule::call(fn () => Cache::forever(SystemHealth::HEARTBEAT, now()->toIso8601String()))->everyMinute()->name('scheduler-heartbeat');
