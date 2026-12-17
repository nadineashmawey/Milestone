<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Support\Navigation;

class ProjectPolicy
{
    public function before(User $user): ?bool
    {
        return Navigation::normalise((string) $user->role) === 'admin' ? true : null;
    }

    /** Only professors create and publish academic projects (UC-02). */
    public function create(User $user): bool
    {
        return Navigation::normalise((string) $user->role) === 'professor';
    }

    /** Exactly one professor owns an academic project. */
    public function view(User $user, Project $project): bool
    {
        if ($this->create($user)) {
            return $project->professor_id === $user->id;
        }

        return Navigation::normalise((string) $user->role) === 'ta'
            && $project->teachingAssistants()->where('users.id', $user->id)->wherePivotNull('revoked_at')->exists();
    }

    /** Drafts can be edited and published; published projects are locked here. */
    public function update(User $user, Project $project): bool
    {
        return $this->view($user, $project) && $project->isDraft();
    }

    public function comment(User $user, Project $project): bool
    {
        return $this->view($user, $project) && Navigation::normalise((string) $user->role) === 'ta';
    }

    public function review(User $user, Project $project): bool
    {
        return $this->comment($user, $project)
            && $project->teachingAssistants()->where('users.id', $user->id)
                ->wherePivot('permission', 'full_review')->wherePivotNull('revoked_at')->exists();
    }
}
