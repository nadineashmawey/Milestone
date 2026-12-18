<?php

namespace App\Http\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectRequest;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Project;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Services\AcademicNotifications;
use App\Services\CourseAccess;
use App\Support\CurrentUser;
use App\Support\ProfessorProjects;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The professor's academic projects: the Create project wizard (Nadine's page), My projects and the project page.
 */
class ProjectController extends Controller
{
    public function index(Request $request, ProfessorProjects $projects): View
    {
        $professor = $this->professor();

        return view('professor.projects.index', [
            'state' => $projects->state($request),
            'list' => $projects->list($professor, $request->only(['q', 'course', 'status', 'sort'])),
            'filters' => [
                'q' => (string) $request->query('q', ''),
                'course' => (string) $request->query('course', ''),
                'status' => (string) $request->query('status', ''),
                'sort' => $request->query('sort') === 'deadline' ? 'deadline' : 'newest',
            ],
            'courses' => Course::forProfessor($professor)->with('members')->orderByDesc('code')->get(),
            'total' => Project::ownedBy($professor)->count(),
        ]);
    }

    public function create(): View
    {
        $this->authorizeFor('create', Project::class);

        return $this->wizard(null);
    }

    public function edit(Project $project): View
    {
        $this->authorizeFor('update', $project);

        return $this->wizard($project->load(['milestones', 'criteria']));
    }

    public function store(StoreProjectRequest $request): RedirectResponse|JsonResponse
    {
        $professor = $this->professor();
        $key = $request->input('submission_key');

        // A second click or a resend of the same wizard page opens the project the first one created.
        if ($key && ($existing = Project::ownedBy($professor)->where('submission_key', $key)->first())) {
            return $this->redirectTo($existing);
        }

        try {
            $project = DB::transaction(function () use ($request, $professor, $key) {
                $this->checkAllowance($request);
                $project = Project::create([...$this->attributes($request), 'professor_id' => $professor->id, 'submission_key' => $key]);
                $this->saveChildren($project, $request);
                $this->afterSave($project, $professor, $request);

                return $project;
            });
        } catch (UniqueConstraintViolationException) {
            // Both clicks reached the database at once; the other request created the project.
            return $this->redirectTo(Project::ownedBy($professor)->where('submission_key', $key)->firstOrFail());
        }

        return $this->redirectTo($project);
    }

    public function update(StoreProjectRequest $request, Project $project): RedirectResponse|JsonResponse
    {
        $professor = $this->professor();

        $wasPublished = ! $project->isDraft();

        DB::transaction(function () use ($request, $project, $professor) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $project->teams()->orderBy('id')->lockForUpdate()->get();
            $this->checkAllowance($request, $project);
            if (! $project->isDraft()) {
                if ((int) $request->input('course') !== $project->course_id || ! $request->publishing()) {
                    throw ValidationException::withMessages(['course' => 'A published project keeps its course and cannot return to draft.']);
                }
                $semester = $project->settings['semester'] ?? $project->course?->semester;
                if ($semester && $request->filled('semester') && $request->input('semester') !== $semester) {
                    throw ValidationException::withMessages(['semester' => 'A published project keeps its semester.']);
                }
                $hasGrades = Submission::whereHas('team', fn ($q) => $q->where('project_id', $project->id))->whereNotNull('finalized_at')->exists();
                if ($hasGrades && ((int) $request->input('grade') !== (int) $project->total_grade
                    || $project->criteria->map(fn ($c) => ['name' => $c->name, 'points' => (int) $c->max_points])->values()->all() !== collect($request->input('criteria', []))->map(fn ($c) => ['name' => $c['name'], 'points' => (int) $c['points']])->all()
                    || $project->milestones->pluck('weight')->map(fn ($v) => (int) $v)->all() !== collect($request->input('milestones', []))->pluck('weight')->map(fn ($v) => (int) $v)->all())) {
                    throw ValidationException::withMessages(['grade' => 'Finalized grades protect the project grading structure.']);
                }
                foreach ($project->milestones as $position => $existing) {
                    $incoming = $request->input('milestones.'.$position);
                    if (! $incoming || $incoming['name'] !== $existing->name) {
                        throw ValidationException::withMessages(['milestones' => 'Published milestones keep their names and can’t be removed, because teams already work on them.']);
                    }
                    // FR-19: the professor may move a deadline. It only moves later, so nobody loses time they were promised.
                    if ($existing->due_at && $incoming['deadline'] < $existing->due_at->format('Y-m-d')) {
                        throw ValidationException::withMessages(["milestones.{$position}.deadline" => 'M'.($position + 1).' is already published, so its deadline can only move later.']);
                    }
                }
            }
            $wasPublished = ! $project->isDraft();
            $before = $this->snapshot($project);
            $project->update($this->attributes($request));
            // Existing IDs are retained so links and recorded deadline history remain valid.
            $this->saveChildren($project, $request);
            if ($wasPublished) {
                $this->changed($project, $professor, $before);
            } else {
                $this->afterSave($project, $professor, $request);
            }
        });

        return $this->redirectTo($project->refresh(), $wasPublished ? 'Changes saved.' : null);
    }

    /** @return array<string, mixed> */
    private function snapshot(Project $project): array
    {
        return [
            ...$project->only(['title', 'description', 'goals', 'total_grade', 'team_min', 'team_max', 'leftover_mode', 'settings']),
            'formation_deadline' => $project->formation_deadline?->format('Y-m-d'),
            'milestones' => $project->milestones()->get()->mapWithKeys(fn ($milestone) => [$milestone->name => $milestone->due_at?->format('M j, Y')])->all(),
            'criteria' => $project->criteria()->get()->mapWithKeys(fn ($criterion) => [$criterion->name => (int) $criterion->max_points])->all(),
        ];
    }

    /**
     * FR-19: edits to a published project are audited with the old values, and students hear about new deadlines,
     * team rules and rubrics.
     *
     * @param  array<string, mixed>  $before
     */
    private function changed(Project $project, User $professor, array $before): void
    {
        $after = $this->snapshot($project->refresh());
        $changes = array_filter($after, fn ($value, $key) => $value != $before[$key], ARRAY_FILTER_USE_BOTH);
        if ($changes === []) {
            return;
        }
        AuditLog::record($professor, 'project.updated', $project, ['before' => array_intersect_key($before, $changes), 'after' => $changes]);

        $news = [];
        foreach ($changes['milestones'] ?? [] as $name => $due) {
            if (($before['milestones'][$name] ?? null) !== $due) {
                $news[] = $name.' is now due '.$due;
            }
        }
        $deadlineMoved = $news !== [];
        if (array_intersect_key($changes, array_flip(['team_min', 'team_max', 'leftover_mode', 'formation_deadline']))) {
            $news[] = 'the team rules changed';
        }
        if (array_intersect_key($changes, array_flip(['criteria', 'total_grade']))) {
            $news[] = 'the rubric changed';
        }
        if ($news !== []) {
            Notification::send($project->students()->get(), new AcademicUpdate(
                $project->title.' was updated: '.implode(', ', $news).'.', route('student.projects.show', $project->id), $deadlineMoved ? 'deadlines' : 'announcements'));
        }
    }

    public function show(Project $project, ProfessorProjects $projects): View
    {
        $this->authorizeFor('view', $project);

        return view('professor.projects.show', [
            'project' => $projects->detail($project),
            'projectModel' => $project,
            'copyCourses' => Course::forProfessor($this->professor())->orderByDesc('starts_on')->orderBy('code')->get(),
        ]);
    }

    private function wizard(?Project $project): View
    {
        $professor = $this->professor();

        return view('projects.create', [
            'project' => $project,
            'courses' => Course::forProfessor($professor)->with(['members', 'offerings.semester'])->orderByDesc('code')->get(),
            'submissionKey' => (string) Str::uuid(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(StoreProjectRequest $request): array
    {
        $data = $request->validated();
        $publish = $request->publishing();

        return [
            'course_id' => $data['course'] ?? null,
            'type' => 'academic',
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'goals' => $data['goals'] ?? [],
            'total_grade' => $data['grade'] ?? null,
            'team_min' => $data['team_min'] ?? null,
            'team_max' => $data['team_max'] ?? null,
            'formation_deadline' => $data['team_deadline'] ?? null,
            'leftover_mode' => StoreProjectRequest::LEFTOVER[$data['leftover'] ?? ''] ?? 'auto',
            'status' => $publish ? 'active' : 'draft',
            'published_at' => $publish ? ($request->route('project')?->published_at ?? now()) : null,
            'settings' => [
                'semester' => $data['semester'] ?? null,
                'color' => $data['color'] ?? null,
                'formation' => $data['formation'] ?? null,
                'late_policy' => 'Block after deadline',
                'resubmit' => true,
                'reminders' => $data['reminders'] ?? false,
                'ta_permission' => $data['permission'] ?? null,
            ],
        ];
    }

    private function saveChildren(Project $project, StoreProjectRequest $request): void
    {
        $data = $request->validated();
        $students = collect($data['students'] ?? [])->merge($this->studentsByEmail($project, $request))->unique();
        $project->participants()->sync($students->mapWithKeys(fn ($id) => [$id => ['permission' => 'student']])->union(collect($data['tas'] ?? [])->mapWithKeys(fn ($id) => [$id => ['permission' => ($data['permission'] ?? '') === 'Full review' ? 'review' : 'comment']]))->all());
        app(CourseAccess::class)->copyProjectTas($project, $request->user());
        if ($request->hasFile('brief')) {
            $file = $request->file('brief');
            $content = $file->getContent();
            Attachment::create(['project_id' => $project->id, 'uploader_id' => $request->user()->id, 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType(), 'size' => strlen($content), 'sha256' => hash('sha256', $content), 'content' => $content]);
        }
        $grade = (int) ($data['grade'] ?? 0);

        foreach ($data['milestones'] ?? [] as $position => $milestone) {
            $existing = $project->milestones->firstWhere('position', $position);
            $dueAt = isset($milestone['deadline']) ? $milestone['deadline'].' 17:00:00' : null;
            if (! $project->isDraft() && $existing?->due_at?->format('Y-m-d') === ($milestone['deadline'] ?? null)) {
                $dueAt = $existing->due_at;
            }
            $project->milestones()->updateOrCreate(['position' => $position], [
                'name' => $milestone['name'] ?: 'Milestone '.($position + 1),
                'description' => $milestone['description'] ?? null,
                'due_at' => $dueAt,
                'deliverable_types' => $milestone['deliverable_types'] ?? [],
                'weight' => $milestone['weight'] ?? null,
                'points' => $grade && isset($milestone['weight']) ? (int) round($grade * $milestone['weight'] / 100) : null,
                'position' => $position,
            ]);
        }

        $project->milestones()->where('position', '>=', count($data['milestones'] ?? []))->delete();

        foreach ($data['criteria'] ?? [] as $position => $criterion) {
            $project->criteria()->updateOrCreate(['position' => $position], ['name' => $criterion['name'], 'max_points' => $criterion['points'], 'position' => $position]);
        }
        $project->criteria()->where('position', '>=', count($data['criteria'] ?? []))->delete();
    }

    /**
     * FR-28: students the professor typed by email. Only people Admin imported into the course can join; the Admin
     * hears about every other address, because only an Admin can add accounts.
     *
     * @return Collection<int, int>
     */
    private function studentsByEmail(Project $project, StoreProjectRequest $request): Collection
    {
        $emails = collect(preg_split('/[\s,;]+/', mb_strtolower((string) $request->validated('student_emails')), -1, PREG_SPLIT_NO_EMPTY))->unique();
        if ($emails->isEmpty() || $request->expectsJson() || ! $project->course_id) {
            return collect();
        }
        $found = $project->course()->firstOrFail()->members()->wherePivot('role', 'student')->whereIn('email', $emails)->pluck('users.id', 'email')
            ->mapWithKeys(fn ($id, $email) => [mb_strtolower($email) => $id]);
        $unknown = $emails->diff($found->keys())->values();
        if ($unknown->isNotEmpty()) {
            $shown = $unknown->take(20)->map(fn ($email) => Str::limit($email, 100))->implode(', ').($unknown->count() > 20 ? ' and '.($unknown->count() - 20).' more' : '');
            Notification::send(User::where('role', 'Admin')->where('status', 'active')->get(), new AcademicUpdate(
                $request->user()->name.' asked for students who aren’t on the '.$project->course->code.' roster: '.$shown.'.', route('admin.imports')));
            AuditLog::record($request->user(), 'project.unknown_students', $project, ['count' => $unknown->count()]);
            session()->flash('unknown_students', $shown);
        }

        return $found->values();
    }

    private function afterSave(Project $project, User $professor, StoreProjectRequest $request): void
    {
        if (! $request->publishing()) {
            return;
        }

        AuditLog::record($professor, 'project.published', $project, [
            'title' => $project->title,
            'course_id' => $project->course_id,
            'milestones' => $project->milestones()->count(),
        ]);

        app(AcademicNotifications::class)->published($project);
    }

    private function checkAllowance(StoreProjectRequest $request, ?Project $project = null): void
    {
        if (! $request->publishing()) {
            return;
        }
        $course = Course::whereKey($request->input('course'))->lockForUpdate()->firstOrFail();
        $count = $course->projects()->where('type', 'academic')->where('status', '!=', 'draft')->when($project, fn ($q) => $q->where('id', '!=', $project->id))->count();
        if ($count >= min(3, $course->project_allowance)) {
            throw ValidationException::withMessages(['course' => 'This course has reached its academic project allowance.']);
        }
    }

    /** The page after saving; the wizard's autosave (FR-17) asks for JSON and stays where it is. */
    private function redirectTo(Project $project, ?string $message = null): RedirectResponse|JsonResponse
    {
        if (! $project->isDraft()) {
            rescue(fn () => Artisan::call('assistant:sync')); // so the assistant never quotes an old deadline
        }
        if (request()->expectsJson()) {
            return response()->json(['id' => $project->id, 'action' => route('professor.projects.update', $project), 'saved_at' => now()->display('g:i A')]);
        }

        return redirect()->route('professor.projects.show', $project)
            ->with('success', $message ?? ($project->isDraft() ? 'Draft saved. Nothing was published and no one was invited.' : 'Project published.'));
    }

    private function professor(): User
    {
        $user = CurrentUser::get();
        abort_unless($user !== null, 403);

        return $user;
    }

    private function authorizeFor(string $ability, mixed $subject): void
    {
        abort_unless($this->professor()->can($ability, $subject), 403);
    }
}
