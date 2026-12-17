<?php

namespace App\Http\Controllers;

use App\Models\DeadlineChange;
use App\Models\Project;
use App\Services\DeadlineService;
use Illuminate\Http\Request;

class ProfessorExtensionController extends Controller
{
    public function index(Request $request)
    {
        $projects = Project::ownedBy($request->user())->where('type', 'academic')->where('status', 'active')
            ->with(['teams', 'milestones', 'course'])->get();
        $history = DeadlineChange::whereHas('deadline.team.project', fn ($q) => $q->ownedBy($request->user()))
            ->with(['deadline.team', 'deadline.milestone', 'actor'])->latest('id')->paginate(30);

        return view('extensions.index', ['projects' => $projects, 'history' => $history, 'deadlines' => app(DeadlineService::class)]);
    }

    public function store(Request $request, DeadlineService $service)
    {
        $data = $request->validate([
            'team_id' => ['required', 'integer'], 'milestone_id' => ['required', 'integer'],
            'due_at' => ['required', 'date'], 'expected_due_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'email_reference' => ['required', 'string', 'max:255'], 'confirmed' => ['required', 'accepted'],
        ]);
        $service->change($request->user(), $data);

        return back()->with('success', 'Team deadline extended. History is saved and notifications are queued.');
    }
}
