<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;
use App\Support\ZinaDemoData;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the audit entries (FR-33, NFR-12) that also feed the professor's activity feed.
 * Every entry names its project, so the feed only shows a professor their own projects.
 */
final class Activity
{
    public function __construct(private ZinaDemoData $demo)
    {
    }

    /**
     * @param  array<string, mixed>  $details  "text" is the sentence the feed shows after the actor's name.
     */
    public function record(?User $actor, string $action, Project $project, ?Model $subject = null, array $details = []): AuditLog
    {
        $subject ??= $project;

        // Audit entries can't be changed once written, so the time goes in with the rest.
        return AuditLog::forceCreate([
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'details' => ['project_id' => $project->id, ...$details],
            'created_at' => $this->demo->now(),
        ]);
    }
}
