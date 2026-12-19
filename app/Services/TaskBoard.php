<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Blocker;
use App\Models\Project;
use App\Models\ProjectMessage;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskStatusChange;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Support\AcademicAccess;
use App\Support\ZinaDemoData;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Tasks, the team board, blockers and project chat (SRS 6.5, FR-49 to FR-58, FR-74, FR-80, FR-83).
 *
 * Who may do what:
 * - Academic projects: the professor, and a TA with full review, create official tasks and are the only ones who mark
 *   them Done (FR-49, FR-54, FR-83). The leader adds sub-tasks under an official task (FR-50) and manages the board
 *   (FR-40). Students move their own work between To do, In progress and In review.
 * - Independent projects: the leader creates and assigns any task; members create tasks for themselves (FR-51). The
 *   leader reviews and marks work Done (FR-54).
 * - Blockers go to the project's TAs and professor, or to the leader of an independent project (FR-58).
 */
class TaskBoard
{
    /** FR-76: allowed file types for task and chat attachments, 25 MB each. Macro-enabled Office files are not allowed. */
    public const FILE_TYPES = ['pdf', 'docx', 'xlsx', 'pptx', 'txt', 'csv', 'png', 'jpg', 'jpeg', 'zip'];

    public const MAX_FILE_KB = 25 * 1024;

    public function __construct(private ZinaDemoData $demo, private Activity $activity) {}

    /** The authorized live data shared by both board layouts. */
    public function page(User $user, Project $project, ?int $teamId = null): array
    {
        $team = $this->teamFor($user, $project, $teamId);
        abort_if($team === null, 403);
        $role = $this->authorize($user, $team);
        $team->load(['members', 'leader']);

        $tasks = $team->tasks()->with(['assignee', 'parent'])->withCount(['comments', 'subtasks', 'attachments'])
            ->orderByRaw("case priority when 'high' then 0 when 'medium' then 1 else 2 end")->orderBy('due_at')->get();
        $now = $this->now();
        $done = $tasks->where('status', 'done')->count();

        $teams = $this->isStaff($role)
            ? $project->teams()->orderBy('id')->get()->filter(fn (Team $other) => $this->role($user, $other) !== null)->values()
            : collect([$team]);

        return [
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
            'creation' => $this->creation($role, $team),
            'parents' => $tasks->where('official', true)->whereNull('parent_id')->values(),
            'blockers' => $team->blockers()->with(['reporter', 'responder', 'task'])
                ->orderByRaw("case status when 'open' then 0 when 'acknowledged' then 1 else 2 end")->latest('id')->get(),
            'canAnswer' => $this->canAnswer($role, $team),
            'canReport' => in_array($role, ['leader', 'member'], true),
            'messages' => $this->chat($team),
            'canBroadcast' => $role === 'professor',
            'board' => $this,
            'user' => $user,
        ];
    }

    public function now(): CarbonImmutable
    {
        return $this->demo->now();
    }

    /**
     * How the person relates to this team: professor, reviewer (TA with full review), ta (comment only), leader,
     * member, or null when they have no access.
     */
    public function role(User $user, Team $team): ?string
    {
        $project = $team->project;
        if (($user->status ?? 'active') !== 'active') {
            return null;
        }
        if ($project->isIndependent()) {
            if (! $team->members()->where('users.id', $user->id)->exists()) {
                return null;
            }

            return $team->leader_id === $user->id ? 'leader' : 'member';
        }
        if (AcademicAccess::owns($user, $project)) {
            return 'professor';
        }
        $role = strtolower((string) $user->role);
        if ($role === 'ta') {
            if (! AcademicAccess::reads($user, $project)) {
                return null;
            }

            return $project->participants()->where('users.id', $user->id)->first()?->pivot->permission === 'review' ? 'reviewer' : 'ta';
        }
        if ($role === 'student' && $project->status !== 'draft' && $team->members()->where('users.id', $user->id)->exists()) {
            return $team->leader_id === $user->id ? 'leader' : 'member';
        }

        return null;
    }

    public function isStaff(?string $role): bool
    {
        return in_array($role, ['professor', 'reviewer', 'ta'], true);
    }

    /** Professors and full-review TAs judge academic work; the leader judges independent work (FR-54). */
    public function canReview(?string $role, Team $team): bool
    {
        return $team->project->isIndependent() ? $role === 'leader' : in_array($role, ['professor', 'reviewer'], true);
    }

    public function authorize(User $user, Team $team): string
    {
        $role = $this->role($user, $team);
        abort_if($role === null, 403);

        return $role;
    }

    /**
     * A student's own team on a project, or for staff the team they picked (first team when none was picked).
     */
    public function teamFor(User $user, Project $project, ?int $teamId = null): ?Team
    {
        $teams = $project->teams()->orderBy('id');
        if ($teamId) {
            $team = (clone $teams)->whereKey($teamId)->first();

            return $team && $this->role($user, $team) ? $team : null;
        }
        $own = (clone $teams)->whereHas('members', fn ($q) => $q->where('users.id', $user->id))->first();
        if ($own) {
            return $own;
        }

        return $teams->get()->first(fn (Team $team) => $this->isStaff($this->role($user, $team)));
    }

    /**
     * What the person may create on this team's board (FR-49 to FR-51, FR-83).
     *
     * @return array{official: bool, subtask: bool, any_assignee: bool, own: bool}
     */
    public function creation(?string $role, Team $team): array
    {
        if ($team->project->isIndependent()) {
            return ['official' => false, 'subtask' => $role === 'leader', 'any_assignee' => $role === 'leader', 'own' => in_array($role, ['leader', 'member'], true)];
        }

        $official = in_array($role, ['professor', 'reviewer'], true);

        return ['official' => $official, 'subtask' => $role === 'leader' || $official, 'any_assignee' => $official || $role === 'leader', 'own' => false];
    }

    /**
     * @param  array<string, mixed>  $data  title, description, assignee_id, due_at, priority, parent_id
     */
    public function create(User $actor, Team $team, array $data): Task
    {
        $role = $this->authorize($actor, $team);
        $rules = $this->creation($role, $team);
        $parent = isset($data['parent_id']) ? $team->tasks()->whereKey($data['parent_id'])->first() : null;
        if (isset($data['parent_id']) && ! $parent) {
            throw ValidationException::withMessages(['parent_id' => 'Pick a task from this team.']);
        }

        $academic = ! $team->project->isIndependent();
        if ($academic) {
            // FR-49/FR-50: staff create official tasks; the leader only adds sub-tasks under one.
            abort_unless($rules['official'] || ($rules['subtask'] && $parent), 403);
            if ($role === 'leader' && (! $parent->official)) {
                throw ValidationException::withMessages(['parent_id' => 'Sub-tasks go under an official task.']);
            }
        } else {
            abort_unless($rules['own'], 403);
        }

        $assignee = $data['assignee_id'] ?? null;
        if ($assignee !== null) {
            $assignee = (int) $assignee;
            if (! $team->members()->where('users.id', $assignee)->exists()) {
                throw ValidationException::withMessages(['assignee_id' => 'Pick someone on this team.']);
            }
        }
        // FR-51: a member of an independent project creates tasks for themselves.
        if (! $rules['any_assignee']) {
            $assignee = $actor->id;
        }

        return DB::transaction(function () use ($actor, $team, $data, $parent, $assignee, $academic) {
            $task = Task::create([
                'team_id' => $team->id,
                'assignee_id' => $assignee,
                'created_by' => $actor->id,
                'parent_id' => $parent?->id,
                'official' => $academic && $parent === null,
                'title' => trim($data['title']),
                'description' => $data['description'] ?? null,
                'due_at' => $data['due_at'] ?? null,
                'priority' => $data['priority'] ?? 'medium',
                'status' => 'to_do',
            ]);
            $this->history($task, $actor, null, 'to_do', 'Created');
            $this->activity->record($actor, 'task.created', $team->project, $task, ['text' => 'added the task “'.$task->title.'”', 'team_id' => $team->id]);
            if ($assignee && $assignee !== $actor->id) {
                $this->tell(User::find($assignee), $actor->name.' assigned you “'.$task->title.'” on '.$team->project->title.'.', $task);
            }

            return $task;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(User $actor, Task $task, array $data): Task
    {
        $team = $task->team;
        $role = $this->authorize($actor, $team);
        abort_unless($this->canEdit($actor, $role, $task), 403);

        if (array_key_exists('assignee_id', $data) && $data['assignee_id'] !== null
            && ! $team->members()->where('users.id', (int) $data['assignee_id'])->exists()) {
            throw ValidationException::withMessages(['assignee_id' => 'Pick someone on this team.']);
        }
        $before = $task->assignee_id;
        $task->update(collect($data)->only(['title', 'description', 'assignee_id', 'due_at', 'priority'])->all());
        if ($task->wasChanged('due_at')) {
            $task->forceFill(['overdue_notified_at' => null])->save();
        }
        if ($task->assignee_id && $task->assignee_id !== $before && $task->assignee_id !== $actor->id) {
            $this->tell($task->assignee, $actor->name.' assigned you “'.$task->title.'” on '.$team->project->title.'.', $task);
        }

        return $task;
    }

    /** The creator, the leader (FR-40) and academic staff who create official tasks may edit a task. */
    public function canEdit(User $user, ?string $role, Task $task): bool
    {
        if ($task->official) {
            return in_array($role, ['professor', 'reviewer'], true);
        }

        return $role === 'leader' || $task->created_by === $user->id || in_array($role, ['professor', 'reviewer'], true);
    }

    /**
     * The statuses this person may move the task to (FR-53, FR-54).
     *
     * @return list<string>
     */
    public function moves(User $user, ?string $role, Task $task): array
    {
        $reviewer = $this->canReview($role, $task->team);
        $own = $task->assignee_id === $user->id || $role === 'leader' || ($task->assignee_id === null && in_array($role, ['leader', 'member'], true));

        $allowed = match ($task->status) {
            'to_do' => $own ? ['in_progress'] : [],
            'in_progress' => $own ? ['to_do', 'in_review'] : [],
            'in_review' => array_merge($own ? ['in_progress'] : [], $reviewer ? ['done', 'changes'] : []),
            'done' => $reviewer ? ['in_progress'] : [],
            default => [],
        };

        return array_values(array_unique($allowed));
    }

    /**
     * Move a task. "changes" sends it back to In progress with the Changes requested flag (FR-53).
     */
    public function move(User $actor, Task $task, string $to, ?string $note = null): Task
    {
        $role = $this->authorize($actor, $task->team);
        if (! in_array($to, $this->moves($actor, $role, $task), true)) {
            throw ValidationException::withMessages(['status' => $to === 'done' && ! $this->canReview($role, $task->team)
                ? ($task->team->project->isIndependent() ? 'Only the team leader can mark this task done.' : 'Only the professor or a full-review TA can mark an official task done.')
                : 'This task can’t move there from '.$task->statusLabel().'.']);
        }

        return DB::transaction(function () use ($actor, $task, $to, $note) {
            $task = Task::lockForUpdate()->findOrFail($task->id);
            $from = $task->status;
            $changes = $to === 'changes';
            $status = $changes ? 'in_progress' : $to;
            $task->forceFill([
                'status' => $status,
                'changes_requested' => $changes ? true : ($status === 'in_review' || $status === 'done' ? false : $task->changes_requested),
                'completed_at' => $status === 'done' ? $this->now() : null,
            ])->save();
            $this->history($task, $actor, $from, $status, $changes ? ($note ? 'Changes requested: '.$note : 'Changes requested') : $note);

            $project = $task->team->project;
            $label = Task::STATUSES[$status];
            $this->activity->record($actor, 'task.status', $project, $task, ['text' => 'moved “'.$task->title.'” to '.$label, 'team_id' => $task->team_id]);

            if ($changes || $status === 'done') {
                $this->tell($task->assignee, $actor->name.($changes ? ' asked for changes on “' : ' marked “').$task->title.($changes ? '”.' : '” done.'), $task, 'feedback');
            } elseif ($status === 'in_review') {
                $this->reviewers($task->team)->each(fn (User $person) => $this->tell($person, $actor->name.' sent “'.$task->title.'” for review on '.$project->title.'.', $task));
            }

            return $task;
        });
    }

    /** People who review this team's work: the professor and full-review TAs, or the independent project's leader. */
    public function reviewers(Team $team): Collection
    {
        $project = $team->project;
        if ($project->isIndependent()) {
            return collect([$team->leader])->filter();
        }
        $tas = $project->participants()->where('project_user.permission', 'review')->get()
            ->filter(fn (User $ta) => strtolower($ta->role) === 'ta' && AcademicAccess::reads($ta, $project));

        return $tas->push($project->professor)->filter()->unique('id')->values();
    }

    /** Everyone who answers this team's blockers (FR-58): its TAs and professor, or the independent leader. */
    public function supervisors(Team $team): Collection
    {
        $project = $team->project;
        if ($project->isIndependent()) {
            return collect([$team->leader])->filter();
        }
        $tas = $project->participants()->whereIn('project_user.permission', ['comment', 'review'])->get()
            ->filter(fn (User $ta) => strtolower($ta->role) === 'ta' && AcademicAccess::reads($ta, $project));

        return $tas->push($project->professor)->filter()->unique('id')->values();
    }

    /**
     * FR-57: a comment, with @mentions of teammates and supervisors. Mention by first name or full name.
     */
    public function comment(User $actor, Task $task, string $body): TaskComment
    {
        $this->authorize($actor, $task->team);
        $comment = $task->comments()->create(['user_id' => $actor->id, 'body' => trim($body)]);

        $mentioned = $this->mentions($task->team, $body)->reject(fn (User $person) => $person->id === $actor->id);
        $mentioned->each(fn (User $person) => $this->tell($person, $actor->name.' mentioned you on “'.$task->title.'”: '.str($body)->limit(80), $task));
        if ($task->assignee && $task->assignee_id !== $actor->id && ! $mentioned->contains('id', $task->assignee_id)) {
            $this->tell($task->assignee, $actor->name.' commented on “'.$task->title.'”.', $task);
        }
        $this->activity->record($actor, 'task.comment', $task->team->project, $task, ['text' => 'commented on “'.$task->title.'”', 'team_id' => $task->team_id]);

        return $comment;
    }

    /** People on the team, and its supervisors, whose name follows an @ in the text. */
    public function mentions(Team $team, string $body): Collection
    {
        if (! str_contains($body, '@')) {
            return collect();
        }
        $people = $team->members()->get()->merge($team->project->isIndependent() ? [] : $this->supervisors($team))->unique('id');
        $text = mb_strtolower($body);

        return $people->filter(function (User $person) use ($text) {
            $full = mb_strtolower(trim((string) $person->name));
            $first = mb_strtolower(strtok($full, ' ') ?: $full);

            return str_contains($text, '@'.$full) || preg_match('/@'.preg_quote($first, '/').'\b/u', $text) === 1;
        })->values();
    }

    /** FR-49/FR-76: a student adds their own files to a task; staff may add too. */
    public function attach(User $actor, Task $task, UploadedFile $file): Attachment
    {
        $role = $this->authorize($actor, $task->team);
        abort_unless($this->isStaff($role) || $task->assignee_id === $actor->id || $role === 'leader' || $task->created_by === $actor->id, 403);
        $content = file_get_contents($file->getRealPath());

        return Attachment::create([
            'task_id' => $task->id,
            'project_id' => $task->team->project_id,
            'uploader_id' => $actor->id,
            'label' => 'task',
            'name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'sha256' => hash('sha256', $content),
            'content' => $content,
        ]);
    }

    /**
     * FR-58: a blocker, optionally on one of the team's tasks. An open blocker flags its task Blocked.
     *
     * @param  array{category: string, description: string, task_id?: int|null}  $data
     */
    public function report(User $actor, Team $team, array $data): Blocker
    {
        $role = $this->authorize($actor, $team);
        abort_unless(in_array($role, ['leader', 'member'], true), 403);
        $task = isset($data['task_id']) ? $team->tasks()->whereKey($data['task_id'])->first() : null;
        if (isset($data['task_id']) && ! $task) {
            throw ValidationException::withMessages(['task_id' => 'Pick a task from your team.']);
        }

        return DB::transaction(function () use ($actor, $team, $data, $task) {
            $blocker = Blocker::create([
                'team_id' => $team->id, 'task_id' => $task?->id, 'reported_by' => $actor->id,
                'category' => $data['category'], 'description' => trim($data['description']), 'status' => 'open',
            ]);
            $task?->forceFill(['blocked' => true, 'blocked_reason' => str(trim($data['description']))->limit(250)->toString()])->save();
            $this->activity->record($actor, 'blocker.reported', $team->project, $blocker, ['text' => 'reported a '.strtolower(Blocker::CATEGORIES[$data['category']]).' blocker', 'team_id' => $team->id]);
            $this->supervisors($team)->reject(fn (User $person) => $person->id === $actor->id)
                ->each(fn (User $person) => $person->notify(new AcademicUpdate(
                    $actor->name.' ('.$team->name.', '.$team->project->title.') reported a blocker: '.str($data['description'])->limit(90),
                    route('work.board', ['project' => $team->project_id, 'team' => $team->id]).'#blockers', 'tasks')));

            return $blocker;
        });
    }

    public function canAnswer(?string $role, Team $team): bool
    {
        return $team->project->isIndependent() ? $role === 'leader' : in_array($role, ['professor', 'reviewer', 'ta'], true);
    }

    /** FR-58: acknowledge, respond to or resolve a blocker. */
    public function answer(User $actor, Blocker $blocker, string $action, ?string $response = null): Blocker
    {
        $role = $this->authorize($actor, $blocker->team);
        abort_unless($this->canAnswer($role, $blocker->team), 403);
        if ($blocker->status === 'resolved' && $action !== 'reopen') {
            throw ValidationException::withMessages(['action' => 'This blocker is already resolved.']);
        }

        return DB::transaction(function () use ($actor, $blocker, $action, $response) {
            $now = $this->now();
            $fill = ['responded_by' => $actor->id, 'responded_at' => $now];
            if ($response !== null && trim($response) !== '') {
                $fill['response'] = trim($response);
            }
            $fill['status'] = match ($action) {
                'resolve' => 'resolved',
                'reopen' => 'open',
                default => 'acknowledged',
            };
            $fill['resolved_at'] = $fill['status'] === 'resolved' ? $now : null;
            $blocker->forceFill($fill)->save();

            if ($blocker->task) {
                $stillOpen = $blocker->task->blockers()->where('status', '!=', 'resolved')->exists();
                $blocker->task->forceFill(['blocked' => $stillOpen, 'blocked_reason' => $stillOpen ? $blocker->task->blocked_reason : null])->save();
            }

            $verb = ['resolve' => 'resolved', 'reopen' => 'reopened', 'respond' => 'answered', 'acknowledge' => 'acknowledged'][$action] ?? 'answered';
            $this->activity->record($actor, 'blocker.'.$verb, $blocker->team->project, $blocker, ['text' => $verb.' a blocker', 'team_id' => $blocker->team_id]);
            if ($blocker->reported_by !== $actor->id) {
                $blocker->reporter?->notify(new AcademicUpdate($actor->name.' '.$verb.' your blocker'.($response ? ': '.str($response)->limit(80) : '.'),
                    route('work.board', ['project' => $blocker->team->project_id, 'team' => $blocker->team_id]).'#blockers', 'tasks'));
            }

            return $blocker;
        });
    }

    /** FR-74/FR-80: a message in the team's project chat. Everyone with access may write. */
    public function say(User $actor, Team $team, string $body): ProjectMessage
    {
        $this->authorize($actor, $team);
        $message = ProjectMessage::create(['project_id' => $team->project_id, 'team_id' => $team->id, 'user_id' => $actor->id, 'body' => trim($body)]);
        $this->mentions($team, $body)->reject(fn (User $person) => $person->id === $actor->id)
            ->each(fn (User $person) => $person->notify(new AcademicUpdate($actor->name.' mentioned you in the '.$team->name.' chat: '.str($body)->limit(80),
                route('work.board', ['project' => $team->project_id, 'team' => $team->id]).'#chat', 'tasks')));

        return $message;
    }

    /**
     * FR-34: the professor broadcasts to one project, or to every active project of theirs in the same course
     * (the class). Every student on those projects, and their TAs, are told.
     *
     * @return int how many people were told
     */
    public function broadcast(User $professor, Project $project, string $body, bool $wholeCourse = false): int
    {
        abort_unless(AcademicAccess::owns($professor, $project), 403);
        $projects = $wholeCourse
            ? Project::where('professor_id', $professor->id)->where('course_id', $project->course_id)->where('type', 'academic')->where('status', '!=', 'draft')->get()
            : collect([$project]);

        $people = collect();
        foreach ($projects as $target) {
            ProjectMessage::create(['project_id' => $target->id, 'team_id' => null, 'user_id' => $professor->id, 'body' => trim($body), 'broadcast' => true]);
            $this->activity->record($professor, 'project.broadcast', $target, null, ['text' => 'sent a broadcast']);
            $people = $people->merge($target->students()->get())
                ->merge($target->teams()->with('members')->get()->flatMap->members)
                ->merge($target->participants()->whereIn('project_user.permission', ['comment', 'review'])->get());
        }
        $people = $people->reject(fn (User $person) => $person->id === $professor->id)->unique('id')->values();
        Notification::send($people, new AcademicUpdate('Broadcast from '.$professor->name.' ('.$project->title.'): '.str($body)->limit(120),
            route('work.board', ['project' => $project->id]).'#chat', 'announcements'));

        return $people->count();
    }

    /**
     * The chat a team sees: its own messages and the professor's broadcasts, oldest first.
     *
     * @return Collection<int, ProjectMessage>
     */
    public function chat(Team $team, int $limit = 100): Collection
    {
        return ProjectMessage::with('author')->where('project_id', $team->project_id)
            ->where(fn ($q) => $q->where('team_id', $team->id)->orWhere('broadcast', true))
            ->latest('id')->limit($limit)->get()->reverse()->values();
    }

    /**
     * FR-56: flag overdue tasks and tell the assignee and the leader once. There is no penalty.
     *
     * @return int how many tasks were newly flagged
     */
    public function sweepOverdue(): int
    {
        $count = 0;
        Task::with(['team.project', 'team.leader', 'assignee'])
            ->where('status', '!=', 'done')->whereNotNull('due_at')->where('due_at', '<', $this->now())->whereNull('overdue_notified_at')
            ->chunkById(200, function ($tasks) use (&$count) {
                foreach ($tasks as $task) {
                    $task->forceFill(['overdue_notified_at' => $this->now()])->save();
                    $people = collect([$task->assignee, $task->team?->leader])->filter()->unique('id');
                    $people->each(fn (User $person) => $this->tell($person, '“'.$task->title.'” on '.$task->team->project->title.' is overdue. There is no penalty, but please update it.', $task));
                    $count++;
                }
            });

        return $count;
    }

    private function history(Task $task, User $actor, ?string $from, string $to, ?string $note = null): void
    {
        TaskStatusChange::create(['task_id' => $task->id, 'user_id' => $actor->id, 'from' => $from, 'to' => $to, 'note' => $note ? mb_substr($note, 0, 300) : null, 'created_at' => $this->now()]);
    }

    private function tell(?User $person, string $message, Task $task, ?string $category = 'tasks'): void
    {
        $person?->notify(new AcademicUpdate($message, route('work.tasks.show', $task->id), $category));
    }
}
