<?php

namespace App\Services;

use App\Models\Blocker;
use App\Models\Project;
use App\Models\Submission;
use App\Models\TaIssue;
use App\Models\Task;
use App\Models\User;
use App\Support\AcademicAccess;
use Illuminate\Support\Collection;

/**
 * The TA pages on real data (FR-77 to FR-83): only Academic Projects the TA is explicitly assigned to (FR-78).
 */
class TaWork
{
    public function __construct(private TaskBoard $board, private DeadlineService $deadlines)
    {
    }

    /** @return Collection<int, Project> */
    public function projects(User $ta): Collection
    {
        return Project::where('type', 'academic')->where('status', '!=', 'draft')
            ->whereHas('participants', fn ($q) => $q->where('users.id', $ta->id)->whereIn('project_user.permission', ['comment', 'review']))
            ->with(['course', 'professor', 'milestones', 'teams.members'])->orderBy('id')->get()
            ->filter(fn (Project $project) => AcademicAccess::reads($ta, $project))->values();
    }

    public function permission(User $ta, Project $project): string
    {
        return $project->participants()->where('users.id', $ta->id)->first()?->pivot->permission === 'review' ? 'Full review' : 'Comment only';
    }

    /** @return array<string, mixed> */
    public function dashboard(User $ta): array
    {
        $now = $this->board->now();
        $projects = $this->projects($ta);
        $teamIds = $projects->flatMap->teams->pluck('id');

        // FR-79: upcoming and overdue milestone deadlines for every assigned team, with extensions applied.
        $deadlines = $projects->flatMap(fn (Project $project) => $project->teams->flatMap(fn ($team) => $project->milestones->map(function ($milestone) use ($team, $project, $now) {
            $due = $this->deadlines->effective($team, $milestone);
            $submitted = Submission::where('team_id', $team->id)->where('milestone_id', $milestone->id)->value('status');

            return ['project' => $project, 'team' => $team, 'milestone' => $milestone, 'due' => $due, 'status' => $submitted ?? 'Not started',
                'overdue' => $due && $due->lessThan($now) && $due->greaterThan($now->subDays(14)) && ! $submitted, 'soon' => $due && $due->greaterThanOrEqualTo($now) && $due->lessThan($now->addDays(7))];
        })))->filter(fn ($row) => $row['overdue'] || $row['soon'])->sortBy(fn ($row) => $row['due'])->take(10)->values();

        return [
            'projects' => $projects->map(fn (Project $project) => ['model' => $project, 'permission' => $this->permission($ta, $project)]),
            'queue' => $this->queue($ta)->take(5),
            'deadlines' => $deadlines,
            'blockers' => Blocker::with(['team.project', 'reporter'])->whereIn('team_id', $teamIds)->where('status', '!=', 'resolved')->latest('id')->limit(6)->get(),
            'reviewTasks' => Task::with(['team.project', 'assignee'])->whereIn('team_id', $teamIds)->where('status', 'in_review')->orderBy('due_at')->limit(6)->get(),
            'overdueTasks' => Task::whereIn('team_id', $teamIds)->where('status', '!=', 'done')->where('due_at', '<', $now)->count(),
            'issues' => TaIssue::with('project')->where('reported_by', $ta->id)->where('status', '!=', 'resolved')->latest()->limit(5)->get(),
            'notifications' => $ta->unreadNotifications()->latest()->limit(5)->get(),
            'now' => $now,
        ];
    }

    /**
     * FR-63: submissions waiting on the TA's projects, sorted by deadline.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Submission>
     */
    public function queue(User $ta, array $filters = []): Collection
    {
        $ids = $this->projects($ta)->pluck('id');

        return Submission::with(['team.project', 'milestone'])
            ->whereHas('team', fn ($q) => $q->whereIn('project_id', $ids))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status), fn ($q) => $q->whereIn('status', ['Submitted', 'Needs resubmission']))
            ->when($filters['project'] ?? null, fn ($q, $project) => $q->whereHas('team', fn ($t) => $t->where('project_id', $project)))
            ->when($filters['team'] ?? null, fn ($q, $team) => $q->where('team_id', $team))
            ->when($filters['milestone'] ?? null, fn ($q, $milestone) => $q->where('milestone_id', $milestone))
            ->get()->sortBy(fn (Submission $s) => $this->deadlines->effective($s->team, $s->milestone))->values();
    }
}
