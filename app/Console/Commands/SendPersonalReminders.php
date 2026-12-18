<?php

namespace App\Console\Commands;

use App\Models\PersonalReminder;
use App\Notifications\AcademicUpdate;
use App\Support\Navigation;
use Illuminate\Console\Command;

class SendPersonalReminders extends Command
{
    protected $signature = 'calendar:remind';

    protected $description = 'Send the personal calendar reminders whose time has come';

    public function handle(): int
    {
        PersonalReminder::with('user')->whereNull('sent_at')->where('remind_at', '<=', now())->chunkById(200, function ($reminders) {
            foreach ($reminders as $reminder) {
                // Marked first, and only once, so two runs at the same time can't both send it.
                if (! PersonalReminder::whereKey($reminder->id)->whereNull('sent_at')->update(['sent_at' => now()])
                    || ($reminder->user->status ?? 'active') !== 'active') {
                    continue;
                }
                $reminder->user->notify(new AcademicUpdate('Reminder: '.$reminder->title,
                    route(Navigation::normalise((string) $reminder->user->role).'.calendar.index', ['month' => $reminder->remind_at->format('Y-m')]), 'deadlines'));
            }
        });

        return self::SUCCESS;
    }
}
