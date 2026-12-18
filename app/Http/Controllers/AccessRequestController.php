<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Support\DashboardRoute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * FR-95: someone opened a project they can't see and asks for access. The person who runs the project is told; the
 * answer never says whether the project exists, what it's called or who runs it.
 */
class AccessRequestController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['path' => ['required', 'string', 'max:300'], 'reason' => ['nullable', 'string', 'max:300']]);
        $user = $request->user();
        $project = $this->project($data['path']);
        $owner = $project ? $this->owner($project) : null;

        // One request a day for the same project, so the button can't be used to pester anyone.
        if ($owner && ! $owner->is($user) && Cache::add('access-request:'.$user->id.':'.$project->id, true, now()->addDay())) {
            $reason = filled($data['reason'] ?? null) ? ' Their reason: '.$data['reason'] : '';
            $owner->notify(new AcademicUpdate(
                $user->name.' ('.$user->email.') asked for access to '.$project->title.'.'.$reason,
                $project->isIndependent() ? route('student.team.show', $project->id) : route('professor.projects.show', $project),
                'team_requests',
            ));
            AuditLog::record($user, 'project.access_requested', $project);
        }

        return redirect()->to(DashboardRoute::url($user))->with('access_requested', true);
    }

    private function project(string $path): ?Project
    {
        if (preg_match('~(?:^|/)projects/(\d+)(?:/|$)~', $path, $found)) {
            return Project::find((int) $found[1]);
        }
        if (preg_match('~(?:^|/)tasks/(\d+)(?:/|$)~', $path, $found)) {
            return Task::with('team.project')->find((int) $found[1])?->team?->project;
        }

        return null;
    }

    private function owner(Project $project): ?User
    {
        if ($project->isIndependent()) {
            return $project->teams()->first()?->leader ?? $project->owner;
        }

        return $project->status === 'draft' ? null : $project->professor;
    }
}
