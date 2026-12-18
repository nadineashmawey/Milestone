<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** FR-86: what each student did, each kind of evidence counted on its own. */
class ContributionEvidence
{
    private const NONE = ['completed_tasks' => 0, 'submissions' => 0, 'uploads' => 0, 'comments' => 0];

    public function forTeams(Collection $teams): array
    {
        $ids = $teams->pluck('id');
        $completed = DB::table('tasks')->whereIn('team_id', $ids)->where('status', 'done')
            ->select('team_id', 'assignee_id as user_id')->selectRaw('COUNT(*) AS total')->groupBy('team_id', 'assignee_id')->get();
        $submissions = DB::table('submission_versions')->join('submissions', 'submissions.id', '=', 'submission_versions.submission_id')
            ->whereIn('submissions.team_id', $ids)->select('submissions.team_id', 'submission_versions.submitter_id as user_id')
            ->selectRaw('COUNT(*) AS total')->groupBy('submissions.team_id', 'submission_versions.submitter_id')->get();
        // Every file someone added to the project, on a task or with a submission.
        $uploads = DB::table('attachments')->whereIn('project_id', $teams->pluck('project_id')->unique())
            ->select('project_id', 'uploader_id as user_id')->selectRaw('COUNT(*) AS total')->groupBy('project_id', 'uploader_id')->get()
            ->flatMap(fn ($row) => $teams->where('project_id', $row->project_id)->filter(fn ($team) => $team->members->contains('id', $row->user_id))
                ->map(fn ($team) => (object) ['team_id' => $team->id, 'user_id' => $row->user_id, 'total' => $row->total]));
        $comments = DB::table('task_comments')->join('tasks', 'tasks.id', '=', 'task_comments.task_id')->whereIn('tasks.team_id', $ids)
            ->select('tasks.team_id', 'task_comments.user_id')->selectRaw('COUNT(*) AS total')->groupBy('tasks.team_id', 'task_comments.user_id')->get();
        $students = DB::table('users')->whereIn('id', $comments->pluck('user_id')->unique())->whereRaw('LOWER(role) = ?', ['student'])->pluck('id')->all(); // not the professor's or a TA's comments
        $evidence = [];
        foreach ($teams as $team) {
            foreach ($team->members as $member) {
                $evidence[$team->id][$member->id] = self::NONE;
            }
        }
        foreach (['completed_tasks' => $completed, 'submissions' => $submissions, 'uploads' => $uploads, 'comments' => $comments] as $kind => $rows) {
            foreach ($rows as $row) {
                if ($row->user_id !== null && ($kind !== 'comments' || in_array($row->user_id, $students, false))) {
                    // Someone who left the team keeps the credit for what they did (SC-08).
                    $evidence[$row->team_id][$row->user_id] ??= self::NONE;
                    $evidence[$row->team_id][$row->user_id][$kind] = (int) $row->total;
                }
            }
        }

        return $evidence;
    }
}
