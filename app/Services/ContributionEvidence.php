<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ContributionEvidence
{
    public function forTeams(Collection $teams): array
    {
        $ids = $teams->pluck('id');
        $completed = DB::table('tasks')->whereIn('team_id', $ids)->where('status', 'done')
            ->select('team_id', 'assignee_id as user_id')->selectRaw('COUNT(*) AS total')->groupBy('team_id', 'assignee_id')->get();
        $submissions = DB::table('submission_versions')->join('submissions', 'submissions.id', '=', 'submission_versions.submission_id')
            ->whereIn('submissions.team_id', $ids)->select('submissions.team_id', 'submission_versions.submitter_id as user_id')
            ->selectRaw('COUNT(*) AS total')->groupBy('submissions.team_id', 'submission_versions.submitter_id')->get();
        $uploads = DB::table('attachments')->join('submission_versions', 'submission_versions.id', '=', 'attachments.submission_version_id')
            ->join('submissions', 'submissions.id', '=', 'submission_versions.submission_id')->whereIn('submissions.team_id', $ids)
            ->select('submissions.team_id', 'attachments.uploader_id as user_id')->selectRaw('COUNT(*) AS total')
            ->groupBy('submissions.team_id', 'attachments.uploader_id')->get();
        $comments = DB::table('task_comments')->join('tasks', 'tasks.id', '=', 'task_comments.task_id')->whereIn('tasks.team_id', $ids)
            ->select('tasks.team_id', 'task_comments.user_id')->selectRaw('COUNT(*) AS total')->groupBy('tasks.team_id', 'task_comments.user_id')->get();
        $evidence = [];
        foreach ($teams as $team) {
            foreach ($team->members as $member) {
                $evidence[$team->id][$member->id] = ['completed_tasks' => 0, 'submissions' => 0, 'uploads' => 0, 'comments' => 0];
            }
        }
        foreach (['completed_tasks' => $completed, 'submissions' => $submissions, 'uploads' => $uploads, 'comments' => $comments] as $kind => $rows) {
            foreach ($rows as $row) {
                if (isset($evidence[$row->team_id][$row->user_id])) {
                    $evidence[$row->team_id][$row->user_id][$kind] = $row->total;
                }
            }
        }

        return $evidence;
    }
}
