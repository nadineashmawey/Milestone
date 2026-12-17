<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Blocker;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Services\TaskBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The team board, task pages, blockers and project chat. Students, the professor and assigned TAs share these pages;
 * TaskBoard decides what each of them may do.
 */
class WorkController extends Controller
{
    public function __construct(private TaskBoard $board)
    {
    }

    public function board(Request $request, Project $project): View
    {
        $user = $request->user();
        $team = $this->board->teamFor($user, $project, $request->integer('team') ?: null);
        abort_if($team === null, 403);
        $role = $this->board->authorize($user, $team);
        $team->load(['members', 'leader']);

        $tasks = $team->tasks()->with(['assignee', 'parent'])->withCount(['comments', 'subtasks', 'attachments'])
            ->orderByRaw("case priority when 'high' then 0 when 'medium' then 1 else 2 end")->orderBy('due_at')->get();
        $now = $this->board->now();
        $done = $tasks->where('status', 'done')->count();

        $teams = $this->board->isStaff($role)
            ? $project->teams()->orderBy('id')->get()->filter(fn (Team $other) => $this->board->role($user, $other) !== null)->values()
            : collect([$team]);

        return view('work.board', [
            'project' => $project->load(['course', 'professor']),
            'team' => $team,
            'teams' => $teams,
            'role' => $role,
            'columns' => collect(Task::STATUSES)->map(fn ($label, $status) => ['label' => $label, 'tasks' => $tasks->where('status', $status)->values()]),
            'summary' => [
                'total' => $tasks->count(), 'done' => $done,
                'percent' => $tasks->count() ? (int) round($done / $tasks->count() * 100) : 0,
                'blocked' => $tasks->where('blocked', true)->where('status', '!=', 'done')->count(),
                'overdue' => $tasks->filter(fn (Task $task) => $task->isOverdue($now))->count(),
                'unassigned' => $tasks->whereNull('assignee_id')->count(),
            ],
            'now' => $now,
            'creation' => $this->board->creation($role, $team),
            'parents' => $tasks->where('official', true)->whereNull('parent_id')->values(),
            'blockers' => $team->blockers()->with(['reporter', 'responder', 'task'])
                ->orderByRaw("case status when 'open' then 0 when 'acknowledged' then 1 else 2 end")->latest('id')->get(),
            'canAnswer' => $this->board->canAnswer($role, $team),
            'canReport' => in_array($role, ['leader', 'member'], true),
            'messages' => $this->board->chat($team),
            'canBroadcast' => $role === 'professor',
            'board' => $this->board,
            'user' => $user,
        ]);
    }

    public function store(Request $request, Project $project, Team $team): RedirectResponse
    {
        abort_unless($team->project_id === $project->id, 404);
        $task = $this->board->create($request->user(), $team, $this->taskData($request));

        return redirect()->route('work.board', ['project' => $project->id, 'team' => $team->id])
            ->with('status', '“'.$task->title.'” added to To do.');
    }

    public function show(Request $request, Task $task): View
    {
        $user = $request->user();
        $team = $task->team()->with(['project.course', 'members', 'leader'])->firstOrFail();
        $role = $this->board->authorize($user, $team);
        $task->load(['assignee', 'creator', 'parent', 'subtasks.assignee', 'comments.author', 'history.user', 'attachments' => fn ($q) => $q->select(['id', 'task_id', 'uploader_id', 'name', 'size', 'created_at']), 'blockers.reporter']);

        return view('work.task', [
            'task' => $task,
            'team' => $team,
            'project' => $team->project,
            'role' => $role,
            'moves' => $this->board->moves($user, $role, $task),
            'canEdit' => $this->board->canEdit($user, $role, $task),
            'canAttach' => $this->board->isStaff($role) || $task->assignee_id === $user->id || $role === 'leader' || $task->created_by === $user->id,
            'canReport' => in_array($role, ['leader', 'member'], true),
            'now' => $this->board->now(),
            'fileTypes' => TaskBoard::FILE_TYPES,
        ]);
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $this->board->update($request->user(), $task, $this->taskData($request, editing: true));

        return back()->with('status', 'Task saved.');
    }

    public function status(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([...array_keys(Task::STATUSES), 'changes'])],
            'note' => ['nullable', 'string', 'max:300', Rule::requiredIf($request->input('status') === 'changes')],
        ], ['note.required' => 'Say what needs to change.']);
        $task = $this->board->move($request->user(), $task, $data['status'], $data['note'] ?? null);
        $label = $data['status'] === 'changes' ? 'In progress with changes requested' : Task::STATUSES[$task->status];

        return back()->with('status', '“'.$task->title.'” moved to '.$label.'.');
    }

    public function comment(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000']]);
        $this->board->comment($request->user(), $task, $data['body']);

        return redirect(route('work.tasks.show', $task->id).'#comments')->with('status', 'Comment posted.');
    }

    public function attach(Request $request, Task $task): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.TaskBoard::MAX_FILE_KB, 'mimes:'.implode(',', TaskBoard::FILE_TYPES)],
        ], ['file.mimes' => 'Use PDF, DOCX, XLSX, PPTX, TXT, CSV, PNG, JPG or ZIP. Put code in a ZIP file.', 'file.max' => 'Files can be up to 25 MB.']);
        $file = $this->board->attach($request->user(), $task, $request->file('file'));

        return redirect(route('work.tasks.show', $task->id).'#files')->with('status', $file->name.' uploaded.');
    }

    public function file(Request $request, Attachment $attachment)
    {
        abort_if($attachment->task_id === null, 404);
        $this->board->authorize($request->user(), $attachment->task->team);
        $name = str_replace(['"', "\r", "\n", '/', '\\'], '_', $attachment->name);

        return response($attachment->content)->withHeaders([
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function report(Request $request, Project $project, Team $team): RedirectResponse
    {
        abort_unless($team->project_id === $project->id, 404);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Blocker::CATEGORIES))],
            'description' => ['required', 'string', 'min:'.Blocker::MIN_DESCRIPTION, 'max:2000'],
            'task_id' => ['nullable', 'integer'],
        ], ['description.min' => 'Describe the blocker in at least 20 characters.', 'category.required' => 'Pick what kind of blocker this is.']);
        $this->board->report($request->user(), $team, $data);

        return redirect(route('work.board', ['project' => $project->id, 'team' => $team->id]).'#blockers')
            ->with('status', $project->isIndependent() ? 'Blocker sent to your team leader.' : 'Blocker sent to your TA and professor.');
    }

    public function answer(Request $request, Blocker $blocker): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['acknowledge', 'respond', 'resolve', 'reopen'])],
            'response' => ['nullable', 'string', 'max:2000', Rule::requiredIf($request->input('action') === 'respond')],
        ], ['response.required' => 'Write a response first.']);
        $this->board->answer($request->user(), $blocker, $data['action'], $data['response'] ?? null);

        return redirect(route('work.board', ['project' => $blocker->team->project_id, 'team' => $blocker->team_id]).'#blockers')
            ->with('status', ['acknowledge' => 'Blocker acknowledged.', 'respond' => 'Response sent.', 'resolve' => 'Blocker resolved.', 'reopen' => 'Blocker reopened.'][$data['action']]);
    }

    public function say(Request $request, Project $project, Team $team): RedirectResponse
    {
        abort_unless($team->project_id === $project->id, 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->board->say($request->user(), $team, $data['body']);

        return redirect(route('work.board', ['project' => $project->id, 'team' => $team->id]).'#chat');
    }

    public function broadcast(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'scope' => ['nullable', Rule::in(['project', 'course'])]]);
        $count = $this->board->broadcast($request->user(), $project, $data['body'], ($data['scope'] ?? 'project') === 'course');

        return back()->with('status', 'Broadcast sent to '.$count.' '.str('person')->plural($count).'.');
    }

    /** @return array<string, mixed> */
    private function taskData(Request $request, bool $editing = false): array
    {
        $data = $request->validate([
            'title' => [$editing ? 'sometimes' : 'required', 'string', 'min:3', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'assignee_id' => ['nullable', 'integer'],
            'due_at' => [$editing ? 'sometimes' : 'required', 'date'],
            'priority' => ['nullable', Rule::in(array_keys(Task::PRIORITIES))],
            'parent_id' => ['nullable', 'integer'],
        ], ['title.min' => 'Task titles need at least 3 characters.', 'title.max' => 'Task titles can be up to 150 characters.', 'due_at.required' => 'Pick a due date.']);

        return $editing ? collect($data)->except('parent_id')->all() : $data;
    }
}
