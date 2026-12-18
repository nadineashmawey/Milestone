<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Project;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/** What happens to a project after it has been published (FR-20, FR-23, FR-24). Callers check who may do it. */
final class ProjectLifecycle
{
    /** FR-24: an academic project's records are kept for one year from the day its professor completes it. */
    public const RETENTION_YEARS = 1;

    public function complete(User $professor, Project $project): void
    {
        DB::transaction(function () use ($professor, $project): void {
            $this->expect($project, ['active'], 'Only an active project can be marked completed.');
            $project->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'retention_until' => now()->addYears(self::RETENTION_YEARS),
            ])->save();
            AuditLog::record($professor, 'project.completed', $project, ['retention_until' => $project->retention_until->toDateString()]);
            Notification::send($this->people($project), new AcademicUpdate(
                $project->title.' is completed. You can still read everything in it, but nothing can be changed.', url('/academic-updates'), 'announcements'));
        });
    }

    public function archive(User $actor, Project $project): void
    {
        DB::transaction(function () use ($actor, $project): void {
            $this->expect($project, ['active', 'completed'], 'Only a published project can be archived.');
            $project->forceFill(['status' => 'archived', 'archived_at' => now()])->save();
            AuditLog::record($actor, 'project.archived', $project);
        });
    }

    public function restore(User $actor, Project $project): void
    {
        DB::transaction(function () use ($actor, $project): void {
            $this->expect($project, ['archived'], 'This project isn’t archived.');
            $project->forceFill(['status' => $project->completed_at ? 'completed' : 'active', 'archived_at' => null])->save();
            AuditLog::record($actor, 'project.restored', $project);
        });
    }

    /**
     * FR-23: the structure only, as a draft in another course. Dates move by as many days as the two courses' start
     * dates are apart; a date that then falls outside the new course is left empty for the professor to fill in.
     */
    public function copy(User $professor, Project $project, Course $course): Project
    {
        return DB::transaction(function () use ($professor, $project, $course): Project {
            $shift = $project->course?->starts_on && $course->starts_on
                ? (int) $project->course->starts_on->copy()->startOfDay()->diffInDays($course->starts_on->copy()->startOfDay(), false) : 0;
            $move = function ($date) use ($shift, $course) {
                $moved = $date?->copy()->addDays($shift);

                return $moved && $course->starts_on && $course->ends_on
                    && $moved->between($course->starts_on->copy()->startOfDay(), $course->ends_on->copy()->endOfDay()) ? $moved : null;
            };

            $copy = $project->replicate(['submission_key', 'join_code', 'published_at', 'completed_at', 'retention_until', 'archived_at']);
            $copy->forceFill([
                'course_id' => $course->id, 'professor_id' => $professor->id, 'status' => 'draft',
                'formation_deadline' => $move($project->formation_deadline),
            ])->save();
            foreach ($project->milestones as $milestone) {
                $copy->milestones()->create([...$milestone->only(['name', 'deliverable_types', 'weight', 'points', 'position']), 'due_at' => $move($milestone->due_at)]);
            }
            foreach ($project->criteria as $criterion) {
                $copy->criteria()->create($criterion->only(['name', 'max_points', 'position']));
            }
            AuditLog::record($professor, 'project.copied', $copy, ['from_project_id' => $project->id]);

            return $copy;
        });
    }

    /** @param  list<string>  $statuses */
    private function expect(Project $project, array $statuses, string $message): void
    {
        $status = Project::whereKey($project->id)->lockForUpdate()->value('status');
        if (! in_array($status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function people(Project $project): \Illuminate\Support\Collection
    {
        $tas = $project->participants()->whereIn('project_user.permission', ['comment', 'review'])->get();

        return $project->teams()->with('members')->get()->flatMap->members->merge($tas)->unique('id')->values();
    }
}
