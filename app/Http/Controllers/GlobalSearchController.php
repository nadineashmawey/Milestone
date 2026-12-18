<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Navigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']]);
        $query = trim($validated['q']);
        $user = $request->user();
        $role = Navigation::normalise((string) $user->role);
        $projects = Navigation::projectsFor($user, $role);
        $projectIds = (clone $projects)->pluck('projects.id');

        $projectResults = (clone $projects)
            ->where(fn (Builder $builder) => $builder
                ->where('title', 'like', "%{$query}%")
                ->orWhereHas('course', fn (Builder $course) => $course
                    ->where('code', 'like', "%{$query}%")
                    ->orWhere('name', 'like', "%{$query}%")))
            ->with('course:id,code,name')->limit(6)->get()
            ->map(fn (Project $project) => [
                'type' => 'Project',
                'title' => $project->title,
                'meta' => trim(($project->course?->code ? $project->course->code.' · ' : '').$project->statusLabel()),
                'url' => Navigation::projectUrl($project, $role),
            ]);

        // Only tasks the person may open (FR-08): students see their own teams' tasks. The Admin opens a project's work
        // through a logged support session (FR-91), so tasks stay out of their search.
        $taskResults = $role === 'admin' ? collect() : Task::query()
            ->whereHas('team', fn (Builder $team) => $team->whereIn('project_id', $projectIds)
                ->when($role === 'student', fn (Builder $own) => $own->whereHas('members', fn (Builder $member) => $member->where('users.id', $user->id))))
            ->where(fn (Builder $builder) => $builder
                ->where('title', 'like', "%{$query}%")
                ->orWhere('description', 'like', "%{$query}%"))
            ->with('team.project:id,title')->limit(6)->get()
            ->map(fn (Task $task) => [
                'type' => 'Task',
                'title' => $task->title,
                'meta' => ($task->team?->project?->title ?? 'Project').' · '.$task->statusLabel(),
                'url' => route('work.tasks.show', $task),
            ]);

        $peopleIds = $role === 'admin'
            ? null
            : collect()
                ->merge(DB::table('projects')->whereIn('id', $projectIds)->pluck('professor_id'))
                ->merge(DB::table('projects')->whereIn('id', $projectIds)->pluck('owner_id'))
                ->merge(DB::table('teams')->join('team_user', 'teams.id', '=', 'team_user.team_id')->whereIn('teams.project_id', $projectIds)->pluck('team_user.user_id'))
                ->merge(DB::table('project_ta_permissions')->whereIn('project_id', $projectIds)->whereNull('revoked_at')->pluck('ta_id'))
                ->filter()->unique()->values();

        $people = User::query()
            ->when($peopleIds !== null, fn (Builder $builder) => $builder->whereIn('id', $peopleIds))
            ->where(fn (Builder $builder) => $builder
                ->where('name', 'like', "%{$query}%")
                ->orWhere('email', 'like', "%{$query}%")
                ->when($role !== 'student', fn (Builder $staff) => $staff->orWhere('student_id', 'like', "%{$query}%")))
            ->limit(6)->get()
            ->map(fn (User $person) => [
                'type' => 'Person',
                'title' => $person->name,
                'meta' => ucfirst((string) $person->role).' · '.$person->email,
                'url' => $role === 'admin' ? route('admin.users', ['search' => $person->email]) : null,
            ]);

        return response()->json(['items' => $projectResults->concat($taskResults)->concat($people)->values()])
            ->header('Cache-Control', 'private, no-store');
    }
}
