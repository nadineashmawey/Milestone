<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\RiskEstimate;
use App\Services\ContributionEvidence;
use App\Services\RiskService;
use App\Support\AcademicAccess;
use Illuminate\Http\Request;

class ProfessorRiskRadarController extends Controller
{
    public function index(Request $request)
    {
        $projects = Project::ownedBy($request->user())->where('type', 'academic')->where('status', 'active')
            ->with(['teams.members', 'teams.tasks', 'milestones'])->get();
        $estimates = RiskEstimate::whereHas('team.project', fn ($q) => $q->ownedBy($request->user()))->with('milestone')->orderBy('updated_at')->get()->keyBy('team_id');
        $evidence = app(ContributionEvidence::class)->forTeams($projects->flatMap->teams);

        return view('risk-radar.index', compact('projects', 'estimates', 'evidence'));
    }

    public function refresh(Request $request, Project $project, RiskService $service)
    {
        abort_unless(AcademicAccess::owns($request->user(), $project), 403);
        foreach ($project->teams as $team) {
            $milestone = $service->next($team);
            if ($milestone) {
                $service->estimate($team, $milestone);
            }
        }

        return back()->with('success', 'Risk refresh completed for upcoming team deadlines. Unavailable results are labelled.');
    }
}
