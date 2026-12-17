<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Services\StudentProjects;
use App\Services\TaskBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * My Projects, the project overview and My Tasks (FR-08, FR-57, FR-92), read from the database for every account.
 */
class ProjectController extends Controller
{
    public function __construct(private StudentProjects $projects, private TaskBoard $board)
    {
    }

    public function index(Request $request): View
    {
        $student = $request->user();
        $now = $this->board->now();
        $search = trim((string) $request->query('q', ''));
        $kind = $request->query('kind');

        $all = Project::visibleToStudent($student)->with(['course', 'professor', 'milestones'])->orderBy('id')->get();
        $cards = $all->map(function (Project $project) use ($student, $now) {
            $team = $this->projects->teamOf($project, $student);
            $summary = $this->projects->summary($project, $team);
            $next = $project->isIndependent() ? null : $project->nextMilestone($now);
            $open = $team ? $team->tasks()->where('assignee_id', $student->id)->where('status', '!=', 'done')->count() : 0;

            return [
                'id' => (string) $project->id,
                'title' => $project->title,
                'kind' => $project->isIndependent() ? 'Independent' : 'Academic',
                'course' => $project->isIndependent() ? 'Student-led' : $project->course?->label(),
                'professor' => $project->professor?->name,
                'team' => $team?->name ?? ($project->isIndependent() ? null : 'No team yet'),
                'members' => $team ? $team->members()->count() : 0,
                'progress' => $summary['progress'],
                'archived' => $project->status === 'archived',
                'next' => $next ? $next->title.' due '.$next->due_at->format('M j') : ($open ? $open.' open '.str('task')->plural($open).' for you' : 'No open tasks for you'),
            ];
        });

        $visible = $cards
            ->when($search !== '', fn ($c) => $c->filter(fn ($card) => str_contains(mb_strtolower($card['title'].' '.$card['course']), mb_strtolower($search))))
            ->when(in_array($kind, ['Academic', 'Independent', 'Completed'], true), fn ($c) => $c->filter(fn ($card) => $kind === 'Completed' ? $card['archived'] : ($card['kind'] === $kind && ! $card['archived'])))
            ->values();

        return view('student.projects', ['projects' => $visible->all(), 'total' => $cards->count(), 'search' => $search, 'kind' => $kind]);
    }

    public function show(Request $request, string $project): View
    {
        $student = $request->user();
        $record = $this->projects->find($student, $project);
        abort_if($record === null, 404);
        $record->load(['course', 'professor', 'milestones']);
        $team = $this->projects->teamOf($record, $student);
        $now = $this->board->now();
        $tasks = $team ? $team->tasks()->with('assignee')->get() : collect();

        return view('student.project-detail', [
            'project' => $record,
            'team' => $team?->load(['members', 'leader']),
            'summary' => $this->projects->summary($record, $team),
            'next' => $record->isIndependent() ? null : $record->nextMilestone($now),
            'due' => fn ($milestone) => $this->projects->due($milestone, $team),
            'mine' => $tasks->where('assignee_id', $student->id)->where('status', '!=', 'done')->sortBy('due_at')->values(),
            'counts' => collect(Task::STATUSES)->map(fn ($label, $status) => $tasks->where('status', $status)->count()),
            'overdue' => $tasks->filter(fn (Task $task) => $task->isOverdue($now))->count(),
            'openBlockers' => $team ? $team->blockers()->where('status', '!=', 'resolved')->count() : 0,
            'broadcasts' => \App\Models\ProjectMessage::with('author')->where('project_id', $record->id)->where('broadcast', true)->latest('id')->limit(3)->get(),
            'now' => $now,
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->project_type === 'independent', 403);

        return view('student.project-create');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->project_type === 'independent', 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        // Saved for good: independent projects belong to the student who created them and have no professor.
        $project = Project::create([
            'type' => 'independent',
            'owner_id' => $request->user()->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => 'active',
            'published_at' => now(),
        ]);
        $this->projects->independentTeam($project);

        return redirect()->route('student.projects.show', $project->id)->with('success', 'Independent project created.');
    }

    /** FR-57: My Tasks, every task assigned to the student across their projects. */
    public function tasks(Request $request): View
    {
        $student = $request->user();
        $now = $this->board->now();
        $filter = $request->query('show', 'open');
        $tasks = Task::with(['team.project', 'parent'])->where('assignee_id', $student->id)
            ->whereHas('team.project', fn ($q) => $q->whereIn('projects.id', Project::visibleToStudent($student)->select('projects.id')))
            ->orderByRaw('case when due_at is null then 1 else 0 end')->orderBy('due_at')->get();

        $shown = match ($filter) {
            'overdue' => $tasks->filter(fn (Task $task) => $task->isOverdue($now)),
            'week' => $tasks->filter(fn (Task $task) => $task->status !== 'done' && $task->due_at && $task->due_at->between($now, $now->addDays(7))),
            'review' => $tasks->where('status', 'in_review'),
            'done' => $tasks->where('status', 'done'),
            'all' => $tasks,
            default => $tasks->where('status', '!=', 'done'),
        };

        return view('student.tasks', [
            'tasks' => $shown->values(),
            'filter' => $filter,
            'counts' => [
                'open' => $tasks->where('status', '!=', 'done')->count(),
                'overdue' => $tasks->filter(fn (Task $task) => $task->isOverdue($now))->count(),
                'week' => $tasks->filter(fn (Task $task) => $task->status !== 'done' && $task->due_at && $task->due_at->between($now, $now->addDays(7)))->count(),
                'review' => $tasks->where('status', 'in_review')->count(),
                'done' => $tasks->where('status', 'done')->count(),
                'all' => $tasks->count(),
            ],
            'now' => $now,
        ]);
    }

    /** Old /student/tasks/{task} links open the shared task page. */
    public function task(string $task): RedirectResponse
    {
        abort_unless(ctype_digit($task), 404);

        return redirect()->route('work.tasks.show', (int) $task);
    }
}
