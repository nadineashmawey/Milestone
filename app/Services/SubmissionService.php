<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Milestone;
use App\Models\Submission;
use App\Models\SubmissionVersion;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmissionService
{
    public function submit(User $actor, array $data): SubmissionVersion
    {
        return DB::transaction(function () use ($actor, $data) {
            // All writes for this team take the same lock, including deadline changes.
            $team = Team::with('project')->lockForUpdate()->findOrFail($data['team_id']);
            $milestone = Milestone::findOrFail($data['milestone_id']);
            abort_unless(strtolower($actor->role) === 'student' && $team->leader_id === $actor->id
                && $team->members()->where('users.id', $actor->id)->exists(), 403);
            abort_unless($team->project->type === 'academic' && $team->project->status === 'active'
                && $milestone->project_id === $team->project_id, 403);
            $types = $milestone->deliverable_types ?? ['file', 'link'];
            if (! empty($data['files']) && ! array_intersect($types, ['file', 'slides', 'images'])) {
                throw ValidationException::withMessages(['files' => 'This milestone accepts links only.']);
            }
            if (! empty($data['links']) && ! array_intersect($types, ['link', 'github'])) {
                throw ValidationException::withMessages(['links' => 'This milestone requires an uploaded file.']);
            }
            // SUB-3: a first submission after the deadline is accepted and marked Late; changing one waits on DEC-02.
            $due = app(DeadlineService::class)->effective($team, $milestone);
            if (now()->greaterThan($due) && Submission::lateSubmissionClosed($team->id, $milestone->id)) {
                throw ValidationException::withMessages(['milestone_id' => 'The deadline has passed, so the submitted version can’t be changed. Ask your professor about an extension by email.']);
            }
            $submission = Submission::firstOrCreate(['team_id' => $team->id, 'milestone_id' => $milestone->id]);
            if ($submission->finalized_at) {
                throw ValidationException::withMessages(['milestone_id' => 'The grade is finalized. Further submissions are locked.']);
            }
            $version = $submission->versions()->create([
                'number' => $submission->versions()->max('number') + 1, 'submitter_id' => $actor->id,
                'note' => $data['note'] ?? null, 'links' => $data['links'] ?? [],
            ]);
            foreach ($data['files'] ?? [] as $file) {
                $content = $file->getContent();
                Attachment::create([
                    'submission_version_id' => $version->id, 'project_id' => $team->project_id,
                    'uploader_id' => $actor->id, 'name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(), 'size' => strlen($content),
                    'sha256' => hash('sha256', $content), 'content' => $content,
                ]);
            }
            $submission->update(['status' => 'Submitted', 'revision' => $submission->revision + 1]);
            AuditLog::record($actor, 'submission.uploaded', $version, ['number' => $version->number]);
            app(AcademicNotifications::class)->team($team, 'New submission: '.$milestone->name.' (version '.$version->number.').');

            return $version;
        });
    }
}
