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

    /** Owned drafts and active projects can be edited with validation. TAs can view a project, never edit it. */
    public function update(User $user, Project $project): bool
    {
        return $this->create($user) && $this->view($user, $project) && in_array($project->status, ['draft', 'active']);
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
