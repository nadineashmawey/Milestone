<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Project;
use App\Models\SubmissionVersion;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * FR-86: a student's own evidence on a project, each kind listed apart and never added up into a score.
 * FR-48: someone removed from a project keeps reading their own records until its retention period ends.
 */
final class OwnRecords
{
    /** @return array{tasks: Collection, submissions: Collection, uploads: Collection, comments: Collection} */
    public function of(User $student, Project $project): array
    {
        $teams = $project->teams()->pluck('id');

        return [
            'tasks' => Task::whereIn('team_id', $teams)->where('assignee_id', $student->id)->where('status', 'done')->orderByDesc('completed_at')->get(['id', 'title', 'completed_at']),
            'submissions' => SubmissionVersion::with('submission.milestone:id,name')->where('submitter_id', $student->id)
                ->whereHas('submission', fn ($query) => $query->whereIn('team_id', $teams))->latest()->get(),
            'uploads' => Attachment::where('project_id', $project->id)->where('uploader_id', $student->id)->latest()->get(['id', 'name', 'size', 'created_at']),
            'comments' => TaskComment::with('task:id,title')->where('user_id', $student->id)
                ->whereHas('task', fn ($query) => $query->whereIn('team_id', $teams))->latest()->get(),
        ];
    }

    public function exist(User $student, Project $project): bool
    {
        return collect($this->of($student, $project))->contains(fn (Collection $rows) => $rows->isNotEmpty());
    }

    /**
     * Projects the student left or was removed from and still has records on. The student doesn't see the project itself.
     *
     * @return Collection<int, Project>
     */
    public function past(User $student): Collection
    {
        return Project::with('course')->where('status', '!=', 'draft')
            ->where(fn ($query) => $query->whereNull('retention_until')->orWhere('retention_until', '>', now()))
            ->whereDoesntHave('teams.members', fn ($query) => $query->where('users.id', $student->id))
            ->where(fn ($query) => $query
                ->whereHas('teams.tasks', fn ($task) => $task->where('assignee_id', $student->id)->where('status', 'done'))
                ->orWhereHas('teams.tasks.comments', fn ($comment) => $comment->where('user_id', $student->id))
                ->orWhereHas('teams.submissions.versions', fn ($version) => $version->where('submitter_id', $student->id))
                ->orWhereIn('id', Attachment::where('uploader_id', $student->id)->whereNotNull('project_id')->select('project_id')))
            ->orderBy('title')->get();
    }
}
