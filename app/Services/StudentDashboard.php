<?php

namespace App\Services;

use App\Models\Grade;
use App\Models\JoinRequest;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\Submission;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamRequest;
use App\Models\User;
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
            'today' => $now->format('l, F j'),
            'greeting' => $this->demo->greeting(),
        ];

        $all = $empty ? collect() : Project::visibleToStudent($student)->with(['course', 'professor', 'milestones'])->orderBy('id')->get();
        $teams = $all->mapWithKeys(fn (Project $project) => [$project->id => $this->projects->teamOf($project, $student)]);
        $current = $all->where('status', '!=', 'archived')->values();
        $archived = $all->where('status', 'archived')->values();

        $invitations = $empty ? collect() : $this->invitationsFor($student);

        if ($current->isEmpty() && $invitations->isEmpty()) {
            return [...$base, 'summary' => 'You’re not in any projects yet.', 'actions' => [], 'projects' => [], 'deadlines' => [], 'tasks' => [], 'completed' => $this->completed($archived, $teams)];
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
            'actions' => $actions,
            'projects' => $projects,
            'deadlines' => $deadlines->all(),
            'tasks' => $tasks->all(),
            'completed' => $this->completed($archived, $teams),
        ];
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
                ->filter(fn (Milestone $milestone) => $milestone->due_at?->greaterThan($now))
                ->map(fn (Milestone $milestone) => [
                    'title' => MilestoneSubmissions::code($milestone).' · '.$milestone->name,
                    'project' => $this->projects->summary($project, $teams[$project->id], 0),
                    'project_id' => $project->id,
                    'due' => $milestone->due_at->toImmutable(),
                    'href' => route('student.milestones.index', $project->id),
                ]))
            ->sortBy(fn (array $deadline) => $deadline['due'])
            ->map(fn (array $deadline) => [
                ...$deadline,
                'day' => $deadline['due']->format('j'),
                'month' => $deadline['due']->format('M'),
                'when' => $deadline['due']->format('D, M j · g:i A'),
                'countdown' => $this->demo->countdown($deadline['due']),
            ])->values();
    }

    /**
     * The student's open tasks, soonest due first.
     *
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, array<string, mixed>>
     */
    private function tasks(User $student, Collection $projects): Collection
    {
        $now = $this->demo->now();
        $byId = $projects->keyBy('id');

        return Task::where('assignee_id', $student->id)->whereIn('project_id', $byId->keys())->where('status', '!=', 'done')
            ->orderByRaw('due_at is null')->orderBy('due_at')->orderBy('id')->get()
            ->map(function (Task $task) use ($now, $byId) {
                $project = $byId[$task->project_id];
                $priority = Task::PRIORITIES[$task->priority];

                return [
                    'title' => $task->title,
                    'project' => ['id' => (string) $project->id, 'title' => $project->title, 'type' => $project->isIndependent() ? 'Independent' : 'Academic'],
                    'due' => $task->due_at?->toImmutable(),
                    'when' => $task->due_at?->format('M j · g:i A') ?? 'No due date',
                    'overdue' => $task->due_at !== null && $task->due_at->lessThan($now),
                    'priority' => $priority,
                    'priority_tone' => ['High' => 'danger', 'Medium' => 'warning', 'Low' => 'neutral'][$priority],
                    'blocked' => $task->blocked_reason,
                    'href' => \App\Support\Navigation::href('student.tasks.index'),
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
            $nextTask = $project->tasks()->where('status', '!=', 'done')->whereNotNull('due_at')->orderBy('due_at')->first();
            $nextLabel = $nextTask ? $nextTask->title.' · '.$nextTask->due_at->format('M j') : 'Add your first task';
            $countdown = $nextTask ? $this->demo->countdown($nextTask->due_at->toImmutable()) : null;
        } else {
            $subtitle = ($project->course?->label() ?? 'Academic project').' · '.($team?->name ?? 'No team yet');
            $nextLabel = $next ? $next['title'].' · '.$next['due']->format('M j') : 'No upcoming milestone';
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
        $resubmit = Submission::whereIn('team_id', $teamIds)->where('status', 'needs_resubmission')->with(['milestone.project', 'team.leader', 'feedback.author'])->get();
        foreach ($resubmit as $submission) {
            $milestone = $submission->milestone;
            $latest = $submission->feedback->last();
            $isLeader = $submission->team->leader?->user_id === $student->id;
            $actions[] = [
                'kind' => 'Changes requested',
                'tone' => 'review',
                'icon' => 'file',
                'title' => MilestoneSubmissions::code($milestone).' '.$milestone->name.' needs a resubmission',
                'detail' => trim(($latest ? ($latest->author?->name ?? 'Your reviewer').': '.Str::limit($latest->body, 90).' ' : '').($milestone->due_at ? 'Due '.$milestone->due_at->format('M j, g:i A').'.' : '')),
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
                'detail' => $task['project']['title'].' · was due '.$task['due']->format('M j').'. No penalty is applied.',
                'href' => $task['href'],
                'cta' => 'Open task',
            ];
        }

        // Join requests on independent projects the student leads.
        $led = $projects->filter(fn (Project $project) => $project->isIndependent() && $teams[$project->id]?->leader?->user_id === $student->id);
        foreach (JoinRequest::whereIn('project_id', $led->pluck('id'))->where('status', 'pending')->with(['user', 'project'])->get() as $request) {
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
        $incoming = TeamRequest::where('recipient_id', $student->id)->where('status', 'pending')->with(['sender', 'project'])->get()
            ->filter(fn (TeamRequest $request) => $this->teams->isForming($request->project));
        foreach ($incoming as $request) {
            $actions[] = [
                'kind' => 'Team request',
                'tone' => 'warning',
                'icon' => 'users',
                'title' => $request->sender->name.' wants to team up',
                'detail' => $request->project->title.' · formation closes '.($this->teams->deadline($request->project)?->format('M j') ?? 'later').'.',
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
                'detail' => 'Independent project · expires '.$invitation->expires_at->format('M j').'.',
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
        return ProjectInvitation::where('status', 'pending')->where('expires_at', '>=', $this->demo->now())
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
            $grades = $team ? Grade::whereIn('submission_id', $team->submissions()->pluck('id'))->whereNotNull('released_at')->get() : collect();
            $score = rtrim(rtrim(number_format((float) $grades->sum('score'), 1), '0'), '.');

            return [
                'title' => $project->title,
                'type' => 'Academic',
                'term' => trim(($project->course?->code ?? '').' · '.($project->course?->semester ?? ''), ' ·'),
                'result' => $grades->isEmpty() ? 'Not graded yet' : $score.' / '.($project->total_grade ?? $grades->sum('out_of')),
                'note' => $grades->isEmpty() ? 'Waiting for the final grade' : 'Grade released by '.($project->professor?->name ?? 'your professor'),
            ];
        })->values()->all();
    }
}
