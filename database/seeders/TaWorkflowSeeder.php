<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\ProjectTaPermission;
use App\Models\TaIssue;
use App\Models\TaReview;
use App\Models\TaTask;
use App\Models\User;
use Illuminate\Database\Seeder;

class TaWorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $ta = User::whereRaw('LOWER(role) = ?', ['ta'])->first();
        $projects = Project::where('type', 'academic')->with(['professor', 'teams', 'milestones'])->take(2)->get();
        if (! $ta || $projects->isEmpty()) return;

        foreach ($projects as $index => $project) {
            ProjectTaPermission::updateOrCreate(
                ['project_id' => $project->id, 'ta_id' => $ta->id],
                ['permission' => $index === 0 ? 'full_review' : 'comment_only', 'assigned_by' => $project->professor_id, 'revoked_at' => null],
            );
        }

        $project = $projects->first();
        TaTask::firstOrCreate(
            ['project_id' => $project->id, 'created_by' => $ta->id, 'title' => 'Review the project ERD'],
            ['team_id' => $project->teams->first()?->id, 'description' => 'Check relationships and cardinalities before the next milestone.', 'priority' => 'high'],
        );
        TaReview::firstOrCreate(
            ['project_id' => $project->id, 'ta_id' => $ta->id, 'feedback' => 'Clarify the cardinalities and add testing ownership.'],
            ['team_id' => $project->teams->first()?->id, 'milestone_id' => $project->milestones->first()?->id, 'permission_snapshot' => 'full_review', 'status' => 'draft'],
        );
        TaIssue::firstOrCreate(
            ['project_id' => $project->id, 'reported_by' => $ta->id, 'title' => 'Repository access is unavailable'],
            ['team_id' => $project->teams->first()?->id, 'description' => 'The assigned team repository cannot be opened.', 'priority' => 'medium', 'status' => 'open'],
        );
    }
}
