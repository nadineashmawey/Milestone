<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

final class AcademicAccess
{
    public static function owns(User $user, Project $project): bool
    {
        return ($user->status ?? 'active') === 'active' && strtolower($user->role) === 'professor'
            && $project->type === 'academic' && $project->professor_id === $user->id;
    }

    public static function reads(User $user, Project $project): bool
    {
        if (($user->status ?? 'active') !== 'active') {
            return false;
        }
        if (self::owns($user, $project)) {
            return true;
        }
        if ($project->type !== 'academic') {
            return false;
        }
        if (strtolower($user->role) === 'ta') {
            return $project->participants()->where('users.id', $user->id)
                ->whereIn('project_user.permission', ['comment', 'review'])->exists()
                && $project->course->members()->where('users.id', $user->id)->where('course_user.role', 'ta')->exists();
        }

        return strtolower($user->role) === 'student' && $project->status !== 'draft'
            && ($project->participants()->where('users.id', $user->id)->where('project_user.permission', 'student')->exists()
                || $project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $user->id))->exists());
    }
}
