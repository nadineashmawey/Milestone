<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Submission;
use App\Models\TaIssue;
use App\Models\Task;
use App\Notifications\AcademicUpdate;
use App\Services\TaWork;
use App\Support\AcademicAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The TA dashboard, review queue, issues and tasks on real data (FR-63, FR-77 to FR-83). */
class TaPagesController extends Controller
{
    public function __construct(private TaWork $work)
    {
    }

    public function dashboard(Request $request): View
    {
        return view('ta.dashboard', $this->work->dashboard($request->user()));
    }

    public function reviews(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['Submitted', 'TA reviewed', 'Needs resubmission', 'Approved', 'Graded'])],
            'project' => ['nullable', 'integer'], 'team' => ['nullable', 'integer'], 'milestone' => ['nullable', 'integer'],
        ]);
        $projects = $this->work->projects($request->user());

        return view('ta.reviews', [
            'submissions' => $this->work->queue($request->user(), $filters),
            'projects' => $projects,
            'filters' => $filters,
            'due' => fn (Submission $s) => app(\App\Services\DeadlineService::class)->effective($s->team, $s->milestone),
        ]);
    }

    /** SUB-7/FR-64/FR-65: the TA reads every version and writes feedback, never a grade. */
    public function submission(Request $request, Submission $submission): View
    {
        $project = $submission->team->project;
        abort_unless(AcademicAccess::reads($request->user(), $project), 403);
        $submission->load(['team.members', 'team.project.criteria', 'milestone',
            'versions' => fn ($q) => $q->latest('number')->with(['attachments' => fn ($q) => $q->select('id', 'submission_version_id', 'name', 'size')]),
            'reviews.reviewer']);

        return view('submissions.show', [
            'submission' => $submission,
            'ta' => true,
            'fullReview' => $this->work->permission($request->user(), $project) === 'Full review',
        ]);
    }

    public function issues(Request $request): View
    {
        $ta = $request->user();

        return view('ta.issues', [
            'issues' => TaIssue::with(['project', 'team', 'comments.author'])->where('reported_by', $ta->id)->latest()->get(),
            'projects' => $this->work->projects($ta),
        ]);
    }

    /** FR-81: report an issue to the professor with the project or team, a description and the date. */
    public function storeIssue(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'project_id' => ['required', 'integer'], 'team_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:160'], 'description' => ['required', 'string', 'min:10', 'max:3000'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
        ]);
        $project = $this->work->projects($request->user())->firstWhere('id', (int) $data['project_id']);
        abort_if($project === null, 403);
        if (! empty($data['team_id'])) {
            abort_unless($project->teams->contains('id', (int) $data['team_id']), 422);
        }
        $issue = TaIssue::create($data + ['reported_by' => $request->user()->id]);
        AuditLog::record($request->user(), 'ta.issue_reported', $issue);
        $project->professor?->notify(new AcademicUpdate($request->user()->name.' reported an issue on '.$project->title.': '.$issue->title, route('professor.teams.index', ['project' => $project->id]).'#ta-issues', 'tasks'));

        return redirect()->route('ta.issues')->with('status', 'Issue sent to '.($project->professor?->name ?? 'the professor').'.');
    }

    public function commentIssue(Request $request, TaIssue $issue): RedirectResponse
    {
        $user = $request->user();
        abort_unless($issue->reported_by === $user->id || AcademicAccess::owns($user, $issue->project), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $issue->comments()->create($data + ['user_id' => $user->id]);

        return back()->with('status', 'Comment added.');
    }

    /** The professor moves a TA's issue along (FR-81: the TA sees the status). */
    public function updateIssue(Request $request, TaIssue $issue): RedirectResponse
    {
        abort_unless(AcademicAccess::owns($request->user(), $issue->project), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'reviewing', 'in_progress', 'resolved'])]]);
        $issue->forceFill(['status' => $data['status'], 'resolved_at' => $data['status'] === 'resolved' ? now() : null])->save();
        AuditLog::record($request->user(), 'ta.issue_'.$data['status'], $issue);
        $issue->reporter?->notify(new AcademicUpdate($request->user()->name.' marked your issue “'.$issue->title.'” as '.str_replace('_', ' ', $data['status']).'.', route('ta.issues'), 'tasks'));

        return back()->with('status', 'Issue marked '.str_replace('_', ' ', $data['status']).'.');
    }

    /** FR-83: tasks across the TA's projects; official tasks waiting in review come first. */
    public function tasks(Request $request): View
    {
        $projects = $this->work->projects($request->user());
        $teamIds = $projects->flatMap->teams->pluck('id');

        return view('ta.tasks', [
            'projects' => $projects,
            'tasks' => Task::with(['team.project', 'assignee'])->whereIn('team_id', $teamIds)->where('status', '!=', 'done')
                ->orderByRaw("case status when 'in_review' then 0 else 1 end")->orderBy('due_at')->get(),
            'now' => app(\App\Services\TaskBoard::class)->now(),
        ]);
    }
}
