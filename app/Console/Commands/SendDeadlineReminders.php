<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\AcademicNotifications;
use App\Services\DeadlineService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendDeadlineReminders extends Command
{
    protected $signature = 'academic:remind';

    protected $description = 'Queue one- and three-day team deadline reminders without duplicates';

    public function handle(DeadlineService $deadlines, AcademicNotifications $notifications): int
    {
        Project::where('type', 'academic')->where('status', 'active')->with(['teams', 'milestones'])->chunkById(25, function ($projects) use ($deadlines, $notifications) {
            foreach ($projects as $project) {
                if (! ($project->settings['reminders'] ?? false)) {
                    continue;
                }
                foreach ($project->teams as $team) {
                    foreach ($project->milestones as $milestone) {
                        $due = $deadlines->effective($team, $milestone);
                        $days = (int) now()->startOfDay()->diffInDays($due->copy()->startOfDay(), false);
                        if (! in_array($days, [1, 3])) {
                            continue;
                        }
                        DB::transaction(function () use ($team, $milestone, $due, $days, $notifications) {
                            $inserted = DB::table('deadline_reminders')->insertOrIgnore([
                                'team_id' => $team->id, 'milestone_id' => $milestone->id, 'due_at' => $due,
                                'days' => $days, 'created_at' => now(), 'updated_at' => now(),
                            ]);
                            if ($inserted) {
                                $notifications->team($team, $milestone->name.' is due in '.$days.' day(s): '.$due->format('M j, Y H:i').'.', 'deadlines');
                            }
                        });
                    }
                }
            }
        });

        return self::SUCCESS;
    }
}
