<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewSubmissionRequest;
use App\Models\Project;
use App\Models\Submission;
use App\Services\ReviewService;
use App\Support\AcademicAccess;
use Illuminate\Http\Request;

class ProfessorSubmissionController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:Submitted,TA reviewed,Needs resubmission,Approved,Graded'],
            'team' => ['nullable', 'integer'], 'milestone' => ['nullable', 'integer'],
        ]);
        $projects = Project::ownedBy($request->user())->where('type', 'academic')->with(['teams', 'milestones'])->get();
        $query = Submission::whereHas('team.project', fn ($q) => $q->ownedBy($request->user()))
            ->with(['team.project', 'milestone']);
        foreach (['status' => 'status', 'team' => 'team_id', 'milestone' => 'milestone_id'] as $filter => $column) {
            $query->when($filters[$filter] ?? null, fn ($q, $value) => $q->where($column, $value));
        }
        $query->orderByRaw('(SELECT due_at FROM milestones WHERE milestones.id = submissions.milestone_id) ASC');

        return view('submissions.index', ['submissions' => $query->paginate(25)->withQueryString(), 'projects' => $projects]);
    }

    public function show(Request $request, Submission $submission)
    {
        abort_unless(AcademicAccess::owns($request->user(), $submission->team->project), 403);
        $submission->load(['team.members', 'team.project.criteria', 'milestone',
            'versions' => fn ($q) => $q->latest('number')->with(['attachments' => fn ($q) => $q->select('id', 'submission_version_id', 'name', 'size')]),
            'reviews.reviewer']);

        return view('submissions.show', compact('submission'));
    }

    public function review(ReviewSubmissionRequest $request, Submission $submission, ReviewService $service)
    {
        abort_unless(AcademicAccess::owns($request->user(), $submission->team->project), 403);
        $service->save($request->user(), $submission, $request->validated());

        return back()->with('success', 'Review saved.');
    }
}
