<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\ProfessorTeams;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Professor Teams (FR-39, FR-41 to FR-45), read from and saved to the database. */
class ProfessorTeamController extends Controller
{
    public function __construct(private ProfessorTeams $teams) {}

    public function index(Request $request): View
    {
        $professor = $request->user();
        $projects = Project::ownedBy($professor)->where('type', 'academic')->orderByDesc('id')->get();
        $project = $request->filled('project') ? $projects->firstWhere('id', $request->integer('project')) : $projects->first();
        abort_if($request->filled('project') && ! $project, 404);

        return view('professor.teams', [
            'projects' => $projects,
            ...($project && ! $project->isDraft() ? $this->teams->page($project->load('course')) : ['project' => $project]),
        ]);
    }

    public function leader(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate(['leader' => ['required', 'integer']]);

        return $this->done($team, $this->teams->setLeader($request->user(), $team, $data['leader']));
    }

    public function rename(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:60']]);

        return $this->done($team, $this->teams->rename($request->user(), $team, $data['name']));
    }

    public function place(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['student_id' => ['required', 'integer', 'exists:users,id'], 'team_id' => ['required', 'integer']]);
        $team = $project->teams()->findOrFail($data['team_id']);

        return $this->done($team, $this->teams->place($request->user(), $team, User::findOrFail($data['student_id'])));
    }

    public function createTeam(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['name' => ['nullable', 'string', 'max:60']]);
        $message = $this->teams->createTeam($request->user(), $project, $data['name'] ?? null);

        return redirect()->route('professor.teams.index', ['project' => $project->id])->with('status', $message);
    }

    public function remove(Request $request, Team $team, User $member): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);

        return $this->done($team, $this->teams->remove($request->user(), $team, $member));
    }

    public function move(Request $request, Team $team, User $member): RedirectResponse
    {
        $data = $request->validate(['team_id' => ['required', 'integer'], 'confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);
        $to = $team->project->teams()->findOrFail($data['team_id']);

        return $this->done($team, $this->teams->remove($request->user(), $team, $member, $to));
    }

    public function swap(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['first' => ['required', 'integer', 'different:second'], 'second' => ['required', 'integer'], 'confirm' => ['accepted']],
            ['confirm.accepted' => 'Tick the box to confirm.', 'first.different' => 'Pick two different students.']);
        $message = $this->teams->swap($request->user(), User::findOrFail($data['first']), User::findOrFail($data['second']), $project);

        return redirect()->route('professor.teams.index', ['project' => $project->id])->with('status', $message);
    }

    public function merge(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'integer'], 'confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);
        $from = $team->project->teams()->findOrFail($data['from']);

        return $this->done($team, $this->teams->merge($request->user(), $team, $from));
    }

    public function split(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate(['students' => ['required', 'array', 'min:1'], 'students.*' => ['integer'], 'confirm' => ['accepted']],
            ['confirm.accepted' => 'Tick the box to confirm.', 'students.required' => 'Pick who moves to the new team.']);

        return $this->done($team, $this->teams->split($request->user(), $team, array_map('intval', $data['students'])));
    }

    public function autoPlace(Request $request, Project $project): RedirectResponse
    {
        $message = $this->teams->autoPlace($request->user(), $project);

        return redirect()->route('professor.teams.index', ['project' => $project->id])->with('status', $message);
    }

    public function decideLeave(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'team_id' => ['nullable', 'integer']]);
        $team = $leave->team;

        return $this->done($team, $this->teams->decideLeave($request->user(), $leave, $data['decision'] === 'approve', $data['team_id'] ?? null));
    }

    private function done(Team $team, string $message): RedirectResponse
    {
        return redirect()->route('professor.teams.index', ['project' => $team->project_id])->with('status', $message);
    }
}
