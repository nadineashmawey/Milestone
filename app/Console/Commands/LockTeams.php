<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\TeamService;
use Illuminate\Console\Command;

/** TEAM-3 and TEAM-4: closes team formation of academic projects whose deadline passed. */
class LockTeams extends Command
{
    protected $signature = 'teams:lock';

    protected $description = 'Cancel pending team requests and place students without a team once formation closes';

    public function handle(TeamService $teams): int
    {
        Project::where('type', 'academic')->where('status', 'active')->whereNotNull('formation_deadline')
            ->chunkById(50, function ($projects) use ($teams) {
                foreach ($projects as $project) {
                    $teams->tidy($project);
                }
            });

        return self::SUCCESS;
    }
}
