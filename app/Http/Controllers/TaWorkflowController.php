<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\TaIssue;
use App\Models\TaReview;
use App\Models\TaTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaWorkflowController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $projects = $request->user()->teachingProjects()->wherePivotNull('revoked_at');

        return response()->json([
            'assigned_projects' => (clone $projects)->count(),
            'open_tasks' => TaTask::where('created_by', $request->user()->id)->whereNotIn('status', ['completed', 'cancelled'])->count(),
            'draft_reviews' => TaReview::where('ta_id', $request->user()->id)->where('status', 'draft')->count(),
            'open_issues' => TaIssue::where('reported_by', $request->user()->id)->where('status', '!=', 'resolved')->count(),
        ]);
    }

    public function assignments(Request $request): JsonResponse
    {
        return response()->json([
            'active' => $request->user()->teachingProjects()->with(['course', 'professor', 'teams'])->get(),
        ]);
    }

    public function tasks(Request $request): JsonResponse
    {
        return response()->json(TaTask::with(['project', 'team'])->where('created_by', $request->user()->id)->latest()->get());
    }

    public function storeTask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'exists:projects,id'], 'team_id' => ['nullable', 'exists:teams,id'],
            'title' => ['required', 'string', 'max:160'], 'description' => ['required', 'string', 'max:3000'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])], 'due_at' => ['nullable', 'date', 'after:now'],
        ]);
        $project = Project::findOrFail($data['project_id']);
        $this->authorize('comment', $project);
        if (! empty($data['team_id'])) {
            abort_unless($project->teams()->whereKey($data['team_id'])->exists(), 422, 'The team does not belong to this project.');
        }
        $task = TaTask::create($data + ['created_by' => $request->user()->id]);
        AuditLog::record($request->user(), 'ta.task_created', $task);

        return response()->json($task, 201);
    }

    public function reviews(Request $request): JsonResponse
    {
        return response()->json(TaReview::with(['project', 'milestone', 'team'])->where('ta_id', $request->user()->id)->latest()->get());
    }

    public function storeReview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'exists:projects,id'], 'milestone_id' => ['nullable', 'exists:milestones,id'],
            'team_id' => ['nullable', 'exists:teams,id'], 'feedback' => ['required', 'string', 'max:5000'],
            'outcome' => ['nullable', Rule::in(['reviewed', 'resubmission_requested'])],
            'status' => ['required', Rule::in(['draft', 'submitted'])],
        ]);
        abort_if($request->hasAny(['grade', 'score', 'points', 'rubric_score']), 422, 'Teaching assistants cannot assign grades or rubric scores.');
        $project = Project::findOrFail($data['project_id']);
        $permission = $project->teachingAssistants()->where('users.id', $request->user()->id)->wherePivotNull('revoked_at')->firstOrFail()->pivot->permission;
        $this->authorize($data['outcome'] ? 'review' : 'comment', $project);
        $review = TaReview::create($data + [
            'ta_id' => $request->user()->id, 'permission_snapshot' => $permission,
            'submitted_at' => $data['status'] === 'submitted' ? now() : null,
        ]);
        AuditLog::record($request->user(), 'ta.review_'.$data['status'], $review);

        return response()->json($review, 201);
    }

    public function issues(Request $request): JsonResponse
    {
        return response()->json(TaIssue::with(['project', 'team', 'comments.author'])->where('reported_by', $request->user()->id)->latest()->get());
    }

    public function storeIssue(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'exists:projects,id'], 'team_id' => ['nullable', 'exists:teams,id'],
            'title' => ['required', 'string', 'max:160'], 'description' => ['required', 'string', 'max:3000'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
        ]);
        $project = Project::findOrFail($data['project_id']);
        $this->authorize('comment', $project);
        $issue = TaIssue::create($data + ['reported_by' => $request->user()->id]);
        AuditLog::record($request->user(), 'ta.issue_reported', $issue);

        return response()->json($issue, 201);
    }

    public function comment(Request $request, TaIssue $issue): JsonResponse
    {
        $this->authorize('comment', $issue->project);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $comment = $issue->comments()->create($data + ['user_id' => $request->user()->id]);
        AuditLog::record($request->user(), 'ta.issue_commented', $issue);

        return response()->json($comment, 201);
    }
}
