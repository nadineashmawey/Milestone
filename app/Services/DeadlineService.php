<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DeadlineChange;
use App\Models\Milestone;
use App\Models\Submission;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\User;
use App\Support\AcademicAccess;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeadlineService
{
    public function effective(Team $team, Milestone $milestone): Carbon
    {
        abort_unless($team->project_id === $milestone->project_id, 404);

        return TeamDeadline::where('team_id', $team->id)->where('milestone_id', $milestone->id)->first()?->due_at
            ?? $milestone->due_at;
    }

    public function change(User $actor, array $data): DeadlineChange
    {
        return DB::transaction(function () use ($actor, $data) {
            $team = Team::with('project.course')->lockForUpdate()->findOrFail($data['team_id']);
            $milestone = Milestone::findOrFail($data['milestone_id']);
            abort_unless(AcademicAccess::owns($actor, $team->project) && $team->project->status === 'active', 403);
            abort_unless($milestone->project_id === $team->project_id, 404);
            $new = Carbon::parse($data['due_at']);
            $current = $this->effective($team, $milestone);
            if (! $current->equalTo(Carbon::parse($data['expected_due_at']))) {
                throw ValidationException::withMessages(['due_at' => 'The deadline changed. Reload before trying again.']);
            }
            if ($new->lessThanOrEqualTo($current) || $new->isPast()
                || $new->greaterThan($team->project->course->ends_on->endOfDay())) {
                throw ValidationException::withMessages(['due_at' => 'Choose a later deadline within the course semester.']);
            }
            if (Submission::where('team_id', $team->id)->where('milestone_id', $milestone->id)->whereNotNull('finalized_at')->exists()) {
                throw ValidationException::withMessages(['milestone_id' => 'This milestone already has a finalized grade.']);
            }
            $deadline = TeamDeadline::firstOrCreate(['team_id' => $team->id, 'milestone_id' => $milestone->id], ['due_at' => $current]);
            $change = $deadline->changes()->create([
                'actor_id' => $actor->id, 'original_due_at' => $milestone->due_at,
                'previous_due_at' => $current, 'new_due_at' => $new,
                'reason' => $data['reason'], 'email_reference' => $data['email_reference'],
            ]);
            $deadline->update(['due_at' => $new]);
            AuditLog::record($actor, 'deadline.extended', $change, ['team_id' => $team->id, 'milestone_id' => $milestone->id]);
            app(AcademicNotifications::class)->team($team, 'Deadline extended for '.$milestone->name.' to '.$new->format('M j, Y H:i').'.', 'deadlines');

            return $change;
        });
    }
}
