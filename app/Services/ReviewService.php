<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Submission;
use App\Models\SubmissionReview;
use App\Models\Team;
use App\Models\User;
use App\Support\AcademicAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewService
{
    public function save(User $actor, Submission $submission, array $data): SubmissionReview
    {
        return DB::transaction(function () use ($actor, $submission, $data) {
            Team::whereKey($submission->team_id)->lockForUpdate()->firstOrFail();
            $submission = Submission::with('team.project.criteria', 'milestone')->lockForUpdate()->findOrFail($submission->id);
            $project = $submission->team->project;
            abort_unless(AcademicAccess::reads($actor, $project) && strtolower($actor->role) !== 'student', 403);
            $professor = AcademicAccess::owns($actor, $project);
            $permission = $project->participants()->where('users.id', $actor->id)->first()?->pivot->permission;
            if (! $professor) {
                abort_unless(in_array($data['action'], ['draft', 'comment', 'reviewed']), 403);
                abort_if($data['action'] === 'reviewed' && $permission !== 'review', 403);
                abort_if(isset($data['grade']) || ! empty($data['scores']) || ! empty($data['adjustments']), 403);
            }
            if ($submission->finalized_at) {
                throw ValidationException::withMessages(['action' => 'The released grade is locked.']);
            }
            if ($submission->revision !== (int) $data['revision']
                || $submission->versions()->max('id') !== (int) $data['version_id']) {
                throw ValidationException::withMessages(['revision' => 'This submission changed. Reload before saving your review.']);
            }
            $maximum = round($project->total_grade * $submission->milestone->weight / 100, 1);
            $grade = $data['grade'] ?? null;
            $scores = $data['scores'] ?? [];
            $criteria = $project->criteria;
            if ($professor && $criteria->isNotEmpty() && ($scores || $data['action'] === 'finalize')) {
                if (count($scores) !== $criteria->count()) {
                    throw ValidationException::withMessages(['scores' => 'Score every rubric criterion.']);
                }
                foreach ($criteria as $criterion) {
                    if (! array_key_exists($criterion->id, $scores) || ! is_numeric($scores[$criterion->id])
                        || $scores[$criterion->id] < 0 || $scores[$criterion->id] > $criterion->max_points) {
                        throw ValidationException::withMessages(['scores' => 'A rubric score is outside its allowed range.']);
                    }
                }
                $grade = round(array_sum($scores) / $criteria->sum('max_points') * $maximum, 1);
            }
            if (($grade !== null && ($grade < 0 || $grade > $maximum)) || ($data['action'] === 'finalize' && $grade === null)) {
                throw ValidationException::withMessages(['grade' => 'Enter a grade between 0 and '.$maximum.'.']);
            }
            $adjustments = $data['adjustments'] ?? [];
            $memberIds = $submission->team->members()->pluck('users.id')->all();
            foreach ($adjustments as $id => $adjustment) {
                if (! in_array((int) $id, $memberIds, true) || $grade === null
                    || empty(trim($adjustment['reason'] ?? '')) || ! is_numeric($adjustment['amount'] ?? null)
                    || $grade + $adjustment['amount'] < 0 || $grade + $adjustment['amount'] > $maximum) {
                    throw ValidationException::withMessages(['adjustments' => 'Adjustments need a current member, evidence reason and a result within the milestone maximum.']);
                }
            }
            $review = $submission->reviews()->create([
                'submission_version_id' => $data['version_id'], 'reviewer_id' => $actor->id,
                'action' => $data['action'], 'feedback' => $data['feedback'] ?? null,
                'scores' => $scores, 'adjustments' => $adjustments, 'grade' => $grade,
            ]);
            $status = match ($data['action']) {
                'resubmit' => 'Needs resubmission', 'approve' => 'Approved',
                'reviewed' => 'TA reviewed', 'finalize' => 'Graded', default => $submission->status,
            };
            $previousStatus = $submission->status;
            $submission->update([
                'status' => $status, 'revision' => $submission->revision + 1,
                'grade' => $data['action'] === 'finalize' ? $grade : null,
                'finalized_at' => $data['action'] === 'finalize' ? now() : null,
            ]);
            AuditLog::record($actor, 'review.'.$data['action'], $review, [
                'previous_status' => $previousStatus, 'status' => $status,
                'grade' => $grade, 'submission_id' => $submission->id,
            ]);
            if ($data['action'] !== 'draft') {
                app(AcademicNotifications::class)->team($submission->team, 'Review posted for '.$submission->milestone->name.': '.$status.'.', 'feedback');
            }

            return $review;
        });
    }
}
