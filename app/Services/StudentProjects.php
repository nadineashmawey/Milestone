<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\ZinaDemoData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Finds the projects a student may open and describes them the same way on every student page.
 * A student only sees projects whose team they're on, or independent projects they created (FR-08).
 */
final class StudentProjects
{
    public function __construct(private ZinaDemoData $demo)
    {
    }

    /**
     * The student acting on the page: the signed-in user, or the demo student when nobody is signed in.
     */
    public function viewer(): ?User
    {
        return CurrentUser::get();
    }

    /**
     * A project by its id, or by the slug of its title (old links such as /student/projects/software-engineering-capstone).
     * Null when it doesn't exist or the student has no access, so a private project is never revealed (FR-95).
     */
    public function find(User $student, string $key): ?Project
    {
        $visible = Project::visibleToStudent($student)->with(['course', 'professor', 'owner']);

        if (ctype_digit($key)) {
            return $visible->whereKey((int) $key)->first();
        }

        return $visible->get()->first(fn (Project $project) => Str::slug($project->title) === $key);
    }

    /**
     * The student's current team on a project. Independent projects have one team; it's created for the owner if missing.
     */
    public function teamOf(Project $project, User $student): ?Team
    {
        if ($project->isIndependent()) {
            $team = $this->independentTeam($project);

            return $team->members()->where('users.id', $student->id)->exists() ? $team : null;
        }

        return $project->teams()->whereHas('members', fn ($member) => $member->where('users.id', $student->id))->first();
    }

    /**
     * When a milestone is due for a team: the professor's extension if there is one, or the project's deadline (FR-70).
     */
    public function due(Milestone $milestone, ?Team $team): ?CarbonImmutable
    {
        $extended = $team ? TeamDeadline::where('team_id', $team->id)->where('milestone_id', $milestone->id)->first() : null;

        return ($extended?->due_at ?? $milestone->due_at)?->toImmutable();
    }

    /**
     * The one team of an independent project. Projects created before teams were stored get one, led by their owner.
     */
    public function independentTeam(Project $project): Team
    {
        $team = $project->teams()->oldest('id')->first() ?? $project->teams()->create(['name' => 'Project team']);

        if ($project->owner_id && ! $team->members()->exists()) {
            $team->members()->syncWithoutDetaching([$project->owner_id]);
            $team->update(['leader_id' => $project->owner_id]);
        }

        if ($project->join_code === null) {
            $project->forceFill(['join_code' => self::newJoinCode($project->title)])->save();
        }

        return $team;
    }

    /**
     * A short code people can join an independent project with, like CNA-7Q4K.
     */
    public static function newJoinCode(string $title): string
    {
        $initials = Str::upper(collect(preg_split('/\s+/', trim($title)) ?: [])->map(fn ($word) => mb_substr($word, 0, 1))->take(3)->implode(''));
        $prefix = preg_replace('/[^A-Z0-9]/', '', $initials) ?: 'PRJ';

        do {
            $code = $prefix.'-'.Str::upper(Str::random(4));
        } while (Project::where('join_code', $code)->exists());

        return $code;
    }

    /**
     * Share of the work that's finished: approved or graded milestone weight for academic projects,
     * done tasks for independent ones.
     */
    public function progress(Project $project, ?Team $team): int
    {
        if ($project->isIndependent()) {
            $tasks = $project->tasks()->count();

            return $tasks ? (int) round($project->tasks()->where('tasks.status', 'done')->count() / $tasks * 100) : 0;
        }

        $milestones = $project->milestones;
        $total = $milestones->sum('weight');
        if (! $team || ! $total) {
            return 0;
        }

        $finished = $team->submissions()->whereIn('status', ['Approved', 'Graded'])->pluck('milestone_id');

        return (int) round($milestones->whereIn('id', $finished)->sum('weight') / $total * 100);
    }

    /**
     * The project as the student pages show it.
     *
     * @return array<string, mixed>
     */
    public function summary(Project $project, ?Team $team, ?int $progress = null): array
    {
        $progress ??= $this->progress($project, $team);
        $independent = $project->isIndependent();

        [$status, $tone] = match (true) {
            $project->status === 'archived' => ['Completed', 'neutral'],
            $progress === 0 => ['Just started', 'info'],
            $independent => ['In progress', 'info'],
            default => ['On track', 'success'],
        };

        return [
            'id' => (string) $project->id,
            'title' => $project->title,
            'type' => $independent ? 'Independent' : 'Academic',
            'course' => $project->course?->label(),
            'course_code' => $project->course?->code,
            'professor' => $project->professor?->name,
            'ta' => null,
            'team' => $independent ? null : $team?->name,
            'progress' => $progress,
            'status' => $status,
            'status_tone' => $tone,
        ];
    }

    /**
     * A person as the pages draw them: name, first and last name, email and an avatar colour.
     *
     * @return array<string, mixed>
     */
    public function person(User $user, ?User $viewer = null): array
    {
        $parts = preg_split('/\s+/', trim((string) $user->name), 2) ?: [];

        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'first' => $user->first_name ?: ($parts[0] ?? ''),
            'last' => $user->last_name ?: ($parts[1] ?? ''),
            'email' => $user->email,
            'role' => \App\Support\Navigation::normalise((string) $user->role),
            'avatar' => $user->id % 5,
            'is_viewer' => $viewer && $viewer->is($user),
        ];
    }
}
