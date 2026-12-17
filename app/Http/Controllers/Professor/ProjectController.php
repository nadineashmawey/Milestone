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
use App\Services\AcademicNotifications;
use App\Support\CurrentUser;
use App\Support\ProfessorProjects;
use App\Services\CourseAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function store(StoreProjectRequest $request): RedirectResponse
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

    public function update(StoreProjectRequest $request, Project $project): RedirectResponse
    {
        $professor = $this->professor();

        DB::transaction(function () use ($request, $project, $professor) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $project->teams()->orderBy('id')->lockForUpdate()->get();
            $this->checkAllowance($request, $project);
            if (! $project->isDraft()) {
                if ((int) $request->input('course') !== $project->course_id || ! $request->publishing()) {
                    throw ValidationException::withMessages(['course' => 'A published project keeps its course and cannot return to draft.']);
                }
                $hasGrades = Submission::whereHas('team', fn ($q) => $q->where('project_id', $project->id))->whereNotNull('finalized_at')->exists();
                if ($hasGrades && ((int) $request->input('grade') !== (int) $project->total_grade
                    || $project->criteria->map(fn ($c) => ['name' => $c->name, 'points' => (int) $c->max_points])->values()->all() !== collect($request->input('criteria', []))->map(fn ($c) => ['name' => $c['name'], 'points' => (int) $c['points']])->all()
                    || $project->milestones->pluck('weight')->map(fn ($v) => (int) $v)->all() !== collect($request->input('milestones', []))->pluck('weight')->map(fn ($v) => (int) $v)->all())) {
                    throw ValidationException::withMessages(['grade' => 'Finalized grades protect the project grading structure.']);
                }
                foreach ($project->milestones as $position => $existing) {
                    $incoming = $request->input('milestones.'.$position);
                    if (! $incoming || $incoming['name'] !== $existing->name || $incoming['deadline'] !== $existing->due_at?->format('Y-m-d')) {
                        throw ValidationException::withMessages(['milestones' => 'Preserve published milestones and their original deadlines. Use Team extensions to record approved deadline changes.']);
                    }
                }
            }
            $before = $project->only(['title', 'description', 'goals', 'total_grade', 'team_min', 'team_max', 'settings']);
            $project->update($this->attributes($request));
            AuditLog::record($professor, 'project.updated', $project, ['before' => $before, 'after' => $project->only(array_keys($before))]);
            // Existing IDs are retained so links and recorded deadline history remain valid.
            $this->saveChildren($project, $request);
            $this->afterSave($project, $professor, $request);
        });

        return $this->redirectTo($project);
    }

    public function show(Project $project, ProfessorProjects $projects): View
    {
        $this->authorizeFor('view', $project);

        return view('professor.projects.show', ['project' => $projects->detail($project)]);
    }

    private function wizard(?Project $project): View
    {
        $professor = $this->professor();

        return view('projects.create', [
            'project' => $project,
            'courses' => Course::forProfessor($professor)->with('members')->orderByDesc('code')->get(), // CS 490 first, as the wizard always listed them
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
        $project->participants()->sync(collect($data['students'] ?? [])->mapWithKeys(fn ($id) => [$id => ['permission' => 'student']])->union(collect($data['tas'] ?? [])->mapWithKeys(fn ($id) => [$id => ['permission' => ($data['permission'] ?? '') === 'Full review' ? 'review' : 'comment']]))->all());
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

    private function redirectTo(Project $project): RedirectResponse
    {
        return redirect()->route('professor.projects.show', $project)
            ->with('success', $project->isDraft() ? 'Draft saved. Nothing was published and no one was invited.' : 'Project published.');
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
