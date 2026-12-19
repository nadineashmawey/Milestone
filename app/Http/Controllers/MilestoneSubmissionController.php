<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAcademicSubmissionRequest;
use App\Models\Submission;
use App\Models\Team;
use App\Services\DeadlineService;
use App\Services\SubmissionService;
use Illuminate\Http\Request;

class MilestoneSubmissionController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user()->hasMilestones()) {
            return redirect()->route('student.projects.index');
        }

        $teams = Team::whereHas('members', fn ($q) => $q->where('users.id', $request->user()->id))
            ->whereHas('project', fn ($q) => $q->where('type', 'academic')->where('status', 'active'))
            ->with('project.milestones')->get();
        $submissions = Submission::whereIn('team_id', $teams->pluck('id'))
            ->with(['milestone', 'versions.attachments' => fn ($q) => $q->select('id', 'submission_version_id', 'name', 'size'), 'reviews' => fn ($q) => $q->where('action', '!=', 'draft')->with('reviewer')])->get();

        return view('academic.submissions-student', ['teams' => $teams, 'submissions' => $submissions, 'deadlines' => app(DeadlineService::class)]);
    }

    public function store(StoreAcademicSubmissionRequest $request, SubmissionService $service)
    {
        $version = $service->submit($request->user(), $request->validated());

        return back()->with('success', 'Submission saved. Version '.$version->number.' is available in your history.');
    }
}
