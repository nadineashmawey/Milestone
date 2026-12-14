<?php

namespace App\Http\Requests\Concerns;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\MilestoneSubmissions;
use App\Services\StudentProjects;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;

/**
 * FR-59–61: only the current leader of an Academic team submits, only for the active milestone and only before its
 * deadline. Checked on the server, so a hidden button is never the only protection (FR-08).
 */
trait AuthorizesMilestoneSubmission
{
    public ?User $student = null;

    public ?Project $project = null;

    public ?Team $team = null;

    public ?Milestone $milestone = null;

    public function authorize(): bool
    {
        $projects = app(StudentProjects::class);
        $this->student = $projects->viewer() ?? throw new AuthenticationException;
        $this->project = $projects->find($this->student, (string) $this->route('project'));
        abort_if($this->project === null, 404);

        $submissions = app(MilestoneSubmissions::class);
        $this->milestone = $submissions->milestone($this->project, (string) $this->route('milestone'));
        if ($this->project->isIndependent()) {
            throw new AuthorizationException('Independent projects don’t have official milestone submissions.');
        }
        abort_if($this->milestone === null, 404);

        $this->team = $projects->teamOf($this->project, $this->student);
        $refusal = $submissions->refusal($this->project, $this->team, $this->student, $this->milestone);
        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        return true;
    }
}
