<?php

namespace App\Services;

use App\Models\JoinRequest;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\Submission;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamRequest;
use App\Models\User;
use App\Support\CalendarFile;
use App\Support\ZinaDemoData;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The student dashboard (FR-92): my projects, upcoming tasks and deadlines, completed projects, and the items
 * that need the student (changes requested, overdue tasks, join requests, team requests and invitations).
 */
final class StudentDashboard
{
    public function __construct(private ZinaDemoData $demo, private StudentProjects $projects, private TeamService $teams)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(User $student, bool $empty = false): array
    {
        $now = $this->demo->now();
        $base = [
            'viewer' => $this->projects->person($student),
            'today' => $now->display('l, F j'),
            'greeting' => $this->demo->greeting(),
        ];

        $all = $empty ? collect() : Project::visibleToStudent($student)->with(['course', 'professor', 'milestones'])->orderBy('id')->get();
        $teams = $all->mapWithKeys(fn (Project $project) => [$project->id => $this->projects->teamOf($project, $student)]);
        $current = $all->reject(fn (Project $project) => $project->isFinished())->values();
        $archived = $all->filter(fn (Project $project) => $project->isFinished())->values();

        $invitations = $empty ? collect() : $this->invitationsFor($student);

        if ($current->isEmpty() && $invitations->isEmpty()) {
            return [...$base, 'summary' => 'You’re not in any projects yet.', 'actions' => [], 'projects' => [], 'deadlines' => [], 'tasks' => [], 'completed' => $this->completed($archived, $teams), 'next_step' => null];
        }

        $deadlines = $this->deadlines($current, $teams);
        $tasks = $this->tasks($student, $current);
        $projects = $current->map(fn (Project $project) => $this->card($project, $teams[$project->id], $deadlines))->values()->all();
        $actions = $this->actions($student, $current, $teams, $tasks, $invitations);

        $thisWeek = $deadlines->filter(fn ($deadline) => ! $deadline['countdown']['overdue'] && $deadline['due']->lessThanOrEqualTo($now->addDays(7)))->count();
        $taskCount = $tasks->count();

        return [
            ...$base,
            'summary' => "{$taskCount} ".Str::plural('task', $taskCount).' to focus on, '.$thisWeek.' '.Str::plural('deadline', $thisWeek).' this week.',
            'next_step' => $this->nextStep($actions, $deadlines, $tasks),
            // The first action is already shown as the next step above the list.
            'actions' => array_slice($actions, 1),
            'projects' => $projects,
            'deadlines' => $deadlines->all(),
            'tasks' => $tasks->all(),
            'completed' => $this->completed($archived, $teams),
        ];
    }

    /**
     * The one thing to do first: what's waiting on the student, or else the nearest task or deadline.
     *
     * @param  list<array<string, mixed>>  $actions
     * @param  Collection<int, array<string, mixed>>  $deadlines
     * @param  Collection<int, array<string, mixed>>  $tasks
     * @return array{title: string, detail: string, cta: string, href: string}|null
     */
    private function nextStep(array $actions, Collection $deadlines, Collection $tasks): ?array
    {
        if ($action = $actions[0] ?? null) {
            return ['title' => $action['title'], 'detail' => $action['detail'], 'cta' => $action['cta'], 'href' => $action['href']];
        }
        $deadline = $deadlines->first();
        $task = $tasks->first();
        if ($task && (! $deadline || $task['due']?->lessThan($deadline['due']))) {
            return ['title' => $task['title'], 'detail' => $task['project']['title'].' · due '.$task['when'], 'cta' => 'Open task', 'href' => $task['href']];
        }

        return $deadline ? ['title' => $deadline['title'], 'detail' => $deadline['project']['title'].' · due '.$deadline['when'], 'cta' => 'Open milestone', 'href' => $deadline['href']] : null;
    }

    /**
     * The student's upcoming milestone deadlines as a calendar file, which Google Calendar, Outlook and Apple
     * Calendar all import. Extensions are included (FR-70).
     */
    public function calendar(User $student): string
    {
        $projects = Project::visibleToStudent($student)->whereNotIn('status', Project::FINISHED)->with('milestones')->orderBy('id')->get();
        $teams = $projects->mapWithKeys(fn (Project $project) => [$project->id => $this->projects->teamOf($project, $student)]);

        return CalendarFile::build($this->deadlines($projects, $teams)->map(fn (array $deadline) => [
            'uid' => 'milestone-'.$deadline['milestone_id'],
            'title' => $deadline['title'].' due',
            'description' => $deadline['project']['title'],
            'at' => $deadline['due'],
            'url' => $deadline['href'],
        ])->all());
    }

    /**
     * Upcoming milestones of the student's academic projects, soonest first.
     *
     * @param  Collection<int, Project>  $projects
     * @param  Collection<int, Team|null>  $teams
     * @return Collection<int, array<string, mixed>>
     */
    private function deadlines(Collection $projects, Collection $teams): Collection
    {
        $now = $this->demo->now();

        return $projects->reject(fn (Project $project) => $project->isIndependent())
            ->flatMap(fn (Project $project) => $project->milestones
                ->map(fn (Milestone $milestone) => ['milestone' => $milestone, 'due' => $this->projects->due($milestone, $teams[$project->id])])
                ->filter(fn (array $row) => $row['due']?->greaterThan($now))
                ->map(fn (array $row) => [
                    'title' => MilestoneSubmissions::code($row['milestone']).' · '.$row['milestone']->name,
                    'project' => $this->projects->summary($project, $teams[$project->id], 0),
                    'project_id' => $project->id,
                    'milestone_id' => $row['milestone']->id,
                    'due' => $row['due'],
                    'href' => route('student.milestones.index', $project->id),
                ]))
            ->sortBy(fn (array $deadline) => $deadline['due'])
            ->map(fn (array $deadline) => [
                ...$deadline,
                'day' => $deadline['due']->format('j'),
                'month' => $deadline['due']->format('M'),
                'when' => $deadline['due']->display('D, M j · g:i A'),
                'countdown' => $this->demo->countdown($deadline['due']),
            ])->values();
    }

    /**
     * The student's open tasks, soonest due first; the higher priority first when two are due together.
     *
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, array<string, mixed>>
     */
    private function tasks(User $student, Collection $projects): Collection
    {
        $now = $this->demo->now();
        $byId = $projects->keyBy('id');

        return Task::where('assignee_id', $student->id)->whereHas('team', fn ($team) => $team->whereIn('project_id', $byId->keys()))->where('status', '!=', 'done')
            ->with('team')->get()
            ->sortBy(fn (Task $task) => [$task->due_at?->timestamp ?? PHP_INT_MAX, ['high' => 0, 'medium' => 1, 'low' => 2][$task->priority] ?? 1, $task->id])
            ->map(function (Task $task) use ($now, $byId) {
                $project = $byId[$task->team->project_id];
                $priority = Task::PRIORITIES[$task->priority] ?? 'Medium';

                return [
                    'title' => $task->title,
                    'project' => ['id' => (string) $project->id, 'title' => $project->title, 'type' => $project->isIndependent() ? 'Independent' : 'Academic'],
                    'due' => $task->due_at?->toImmutable(),
                    'when' => $task->due_at?->display('M j · g:i A') ?? 'No due date',
                    'overdue' => $task->due_at !== null && $task->due_at->lessThan($now),
                    'priority' => $priority,
                    'priority_tone' => ['High' => 'danger', 'Medium' => 'warning', 'Low' => 'neutral'][$priority],
                    'blocked' => $task->blocked ? ($task->blocked_reason ?: 'Waiting on something else') : null,
                    'href' => route('work.tasks.show', $task->id),
                ];
            })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $deadlines
     * @return array<string, mixed>
     */
    private function card(Project $project, ?Team $team, Collection $deadlines): array
    {
        $summary = $this->projects->summary($project, $team);
        $next = $deadlines->firstWhere('project_id', $project->id);

        if ($project->isIndependent()) {
            $members = $this->projects->independentTeam($project)->members()->count();
            $subtitle = 'Independent · '.$members.' of '.TeamService::INDEPENDENT_MEMBER_LIMIT.' members · No grading';
            $nextTask = $project->tasks()->where('tasks.status', '!=', 'done')->orderBy('tasks.due_at')->first();
            $nextLabel = $nextTask ? $nextTask->title.' · '.$nextTask->due_at->display('M j') : 'Add your first task';
            $countdown = $nextTask ? $this->demo->countdown($nextTask->due_at->toImmutable()) : null;
        } else {
            $subtitle = ($project->course?->label() ?? 'Academic project').' · '.($team?->name ?? 'No team yet');
            $nextLabel = $next ? $next['title'].' · '.$next['due']->display('M j') : 'No upcoming milestone';
            $countdown = $next['countdown'] ?? null;
        }

        return [
            ...$summary,
            'ring_tone' => $project->isIndependent() ? 'blue' : 'green',
            'subtitle' => $subtitle,
            'next' => $nextLabel,
            'next_countdown' => $countdown,
            'href' => \App\Support\Navigation::href('student.projects.show', ['project' => $project->id]),
        ];
    }

    /**
     * Items that need the student (FR-92).
     *
     * @param  Collection<int, Project>  $projects
     * @param  Collection<int, Team|null>  $teams
     * @param  Collection<int, array<string, mixed>>  $tasks
     * @param  Collection<int, ProjectInvitation>  $invitations
     * @return list<array<string, mixed>>
     */
    private function actions(User $student, Collection $projects, Collection $teams, Collection $tasks, Collection $invitations): array
    {
        $actions = [];
        $teamIds = $teams->filter()->map->id->values();

        // Changes requested on a milestone submission.
        $resubmit = Submission::whereIn('team_id', $teamIds)->where('status', 'Needs resubmission')->with(['milestone.project', 'team', 'reviews.reviewer'])->get();
        foreach ($resubmit as $submission) {
            $milestone = $submission->milestone;
            $latest = $submission->reviews->filter(fn ($review) => $review->action !== 'draft' && filled($review->feedback))->sortBy('id')->last();
            $isLeader = $submission->team->leader_id === $student->id;
            $due = $this->projects->due($milestone, $submission->team);
            $actions[] = [
                'kind' => 'Changes requested',
                'tone' => 'review',
                'icon' => 'file',
                'title' => MilestoneSubmissions::code($milestone).' '.$milestone->name.' needs a resubmission',
                'detail' => trim(($latest ? ($latest->reviewer?->name ?? 'Your reviewer').': '.Str::limit($latest->feedback, 90).' ' : '').($due ? 'Due '.$due->display('M j, g:i A').'.' : '')),
                'href' => route('student.milestones.index', $milestone->project_id),
                'cta' => $isLeader ? 'Resubmit '.MilestoneSubmissions::code($milestone) : 'See the feedback',
            ];
        }

        foreach ($tasks->where('overdue', true) as $task) {
            $actions[] = [
                'kind' => 'Overdue task',
                'tone' => 'danger',
                'icon' => 'clock',
                'title' => $task['title'].' is overdue',
                'detail' => $task['project']['title'].' · was due '.$task['due']->display('M j').'. No penalty is applied.',
                'href' => $task['href'],
                'cta' => 'Open task',
            ];
        }

        // Join requests on independent projects the student leads.
        $led = $projects->filter(fn (Project $project) => $project->isIndependent() && $teams[$project->id]?->leader_id === $student->id);
        foreach (JoinRequest::whereIn('project_id', $led->pluck('id'))->where('status', 'pending')->whereHas('user')->with(['user', 'project'])->get() as $request) {
            $members = $teams[$request->project_id]->members()->count();
            $actions[] = [
                'kind' => 'Join request',
                'tone' => 'warning',
                'icon' => 'users',
                'title' => $request->user->name.' asked to join '.$request->project->title,
                'detail' => 'Independent project · '.$members.' of '.TeamService::INDEPENDENT_MEMBER_LIMIT.' members. Approve or decline the request.',
                'href' => route('student.team.show', $request->project_id),
                'cta' => 'Review request',
            ];
        }

        // Team requests waiting for the student's answer, while formation is open.
        $incoming = TeamRequest::where('recipient_id', $student->id)->where('status', 'pending')->whereHas('sender')->whereHas('project', fn ($project) => $project->where('status', 'active'))->with(['sender', 'project'])->get()
            ->filter(fn (TeamRequest $request) => $this->teams->isForming($request->project));
        foreach ($incoming as $request) {
            $actions[] = [
                'kind' => 'Team request',
                'tone' => 'warning',
                'icon' => 'users',
                'title' => $request->sender->name.' wants to team up',
                'detail' => $request->project->title.' · formation closes '.($this->teams->deadline($request->project)?->display('M j') ?? 'later').'.',
                'href' => route('student.team.show', $request->project_id),
                'cta' => 'Answer request',
            ];
        }

        foreach ($invitations as $invitation) {
            $this->projects->independentTeam($invitation->project); // makes sure the project has a join code
            $actions[] = [
                'kind' => 'Invitation',
                'tone' => 'info',
                'icon' => 'mail',
                'title' => 'You’re invited to join '.$invitation->project->title,
                'detail' => 'Independent project · expires '.$invitation->expires_at->display('M j').'.',
                'href' => route('projects.join', $invitation->project->join_code),
                'cta' => 'Answer invitation',
            ];
        }

        return $actions;
    }

    /**
     * Pending, unexpired invitations addressed to the student by account, email or username.
     *
     * @return Collection<int, ProjectInvitation>
     */
    private function invitationsFor(User $student): Collection
    {
        return ProjectInvitation::where('status', 'pending')->whereHas('project', fn ($project) => $project->whereNotIn('status', Project::FINISHED))->where('expires_at', '>=', $this->demo->now())
            ->where(fn ($query) => $query->where('invitee_id', $student->id)
                ->orWhereRaw('lower(identifier) in (?, ?)', [Str::lower($student->email), $student->username()]))
            ->with('project')->get()
            ->reject(fn (ProjectInvitation $invitation) => $this->projects->teamOf($invitation->project, $student) !== null)
            ->values();
    }

    /**
     * Finished projects with their released result.
     *
     * @param  Collection<int, Project>  $projects
     * @param  Collection<int, Team|null>  $teams
     * @return list<array<string, string>>
     */
    private function completed(Collection $projects, Collection $teams): array
    {
        return $projects->map(function (Project $project) use ($teams) {
            if ($project->isIndependent()) {
                return ['title' => $project->title, 'type' => 'Independent', 'term' => $project->updated_at?->format('F Y') ?? '', 'result' => 'No grade', 'note' => 'Independent projects aren’t graded'];
            }

            $team = $teams[$project->id];
            $grades = $team ? $team->submissions()->whereNotNull('finalized_at')->get() : collect();
            $score = MilestoneSubmissions::points((float) $grades->sum('grade'));

            return [
                'title' => $project->title,
                'type' => 'Academic',
                'term' => trim(($project->course?->code ?? '').' · '.($project->course?->semester ?? ''), ' ·'),
                'result' => $grades->isEmpty() ? 'Not graded yet' : $score.($project->total_grade ? ' / '.$project->total_grade : ''),
                'note' => $grades->isEmpty() ? 'Waiting for the final grade' : 'Grade released by '.($project->professor?->name ?? 'your professor'),
            ];
        })->values()->all();
    }
}
