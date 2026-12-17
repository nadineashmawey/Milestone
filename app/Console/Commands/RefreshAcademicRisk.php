<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\RiskService;
use Illuminate\Console\Command;

class RefreshAcademicRisk extends Command
{
    protected $signature = 'academic:refresh-risk';

    protected $description = 'Refresh next-milestone estimates for active academic teams';

    public function handle(RiskService $service): int
    {
        Project::where('type', 'academic')->where('status', 'active')->with('teams')->chunkById(25, function ($projects) use ($service) {
            foreach ($projects as $project) {
                foreach ($project->teams as $team) {
                    $next = $service->next($team);
                    if ($next) {
                        $service->estimate($team, $next);
                    }
                }
            }
        });

        return self::SUCCESS;
    }
}
