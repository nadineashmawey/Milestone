<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Project;
use App\Models\ProjectTaPermission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the Admin's course and TA tables in step with the ones the professor, student and TA access checks read:
 * course_professor and course_offering_ta with course_user, and project_ta_permissions with project_user.
 */
class CourseAccess
{
    private const PERMISSIONS = ['comment_only' => 'comment', 'full_review' => 'review'];

    /**
     * The professors who may teach the course. Anyone no longer listed loses the course, not their own projects.
     *
     * @param  array<int, int|string>  $ids
     */
    public function setProfessors(Course $course, array $ids): void
    {
        $removed = $course->members()->wherePivot('role', 'professor')->pluck('users.id')->diff($ids);
        $course->members()->detach($removed->all());
        $this->add($course, $ids, 'professor');
    }

    /** @param  array<int, int|string>  $ids */
    public function add(Course $course, array $ids, string $role): void
    {
        $course->members()->syncWithoutDetaching(array_fill_keys($ids, ['role' => $role]));
    }

    /** Takes a TA off the course, and so off its projects. */
    public function removeTa(Course $course, User $ta): void
    {
        $course->members()->wherePivot('role', 'ta')->detach($ta->id);
        foreach ($course->projects as $project) {
            $this->revokeProjectTa($project, $ta->id);
        }
    }

    /** A TA's access to one project, given by the Admin or by accepting an invitation. */
    public function grantProjectTa(Project $project, int $taId, string $permission): void
    {
        $project->participants()->syncWithoutDetaching([$taId => ['permission' => self::PERMISSIONS[$permission]]]);
        if ($project->course) {
            $this->add($project->course, [$taId], 'ta');
        }
    }

    public function revokeProjectTa(Project $project, int $taId): void
    {
        $project->participants()->wherePivotIn('permission', self::PERMISSIONS)->detach($taId);
    }

    /** The other direction: TAs the professor chose in the project wizard, for the TA pages. */
    public function copyProjectTas(Project $project, User $professor): void
    {
        $chosen = $project->participants()->wherePivotIn('permission', self::PERMISSIONS)->get();
        foreach ($chosen as $ta) {
            ProjectTaPermission::updateOrCreate(
                ['project_id' => $project->id, 'ta_id' => $ta->id],
                ['permission' => array_search($ta->pivot->permission, self::PERMISSIONS, true), 'assigned_by' => $professor->id, 'revoked_at' => null],
            );
        }
        ProjectTaPermission::where('project_id', $project->id)->whereNotIn('ta_id', $chosen->modelKeys())
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** Puts an imported student on the roster of the course named in the file. */
    public function enrol(User $student, ?string $courseCode, ?string $semester): void
    {
        $offering = CourseOffering::whereHas('course', fn ($query) => $query->where('code', $courseCode))
            ->whereHas('semester', fn ($query) => $query->where('name', $semester))->first();
        if (! $offering) {
            return;
        }
        $this->add($offering->course, [$student->id], 'student');
        $offering->update(['enrollment_count' => DB::table('course_user')->where('course_id', $offering->course_id)->where('role', 'student')->count()]);
    }
}
