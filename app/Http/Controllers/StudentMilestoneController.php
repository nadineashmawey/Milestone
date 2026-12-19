<?php

namespace App\Http\Controllers;

use App\Http\Requests\DiscardMilestoneDraftRequest;
use App\Http\Requests\StoreMilestoneDraftRequest;
use App\Http\Requests\SubmitMilestoneRequest;
use App\Services\GithubCommits;
use App\Services\MilestoneSubmissions;
use App\Services\StudentProjects;
use App\Support\ZinaDemoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class StudentMilestoneController extends Controller
{
    public function __construct(private StudentProjects $projects, private MilestoneSubmissions $submissions, private ZinaDemoData $demo, private GithubCommits $commits)
    {
    }

    public function index(Request $request, string $project): View|RedirectResponse
    {
        $student = $this->projects->viewer();
        if (! $student) {
            return redirect()->guest(route('login'));
        }

        $model = $this->projects->find($student, $project);
        abort_if($model === null, 404);
        if (! $student->hasMilestones()) {
            return redirect()->route('student.projects.show', $model->id);
        }

        $timeline = $this->submissions->timeline($model, $student);
        $state = $this->demo->state($request);

        if (! $model->isIndependent() && $this->projects->teamOf($model, $student) === null) {
            return view('zina.not-on-a-team', ['page' => 'Milestones']);
        }

        $team = $model->isIndependent() ? null : $this->projects->teamOf($model, $student);
        $repository = $team ? $this->commits->repository($team) : null;

        return view('zina.milestones.index', [
            'github' => $repository ? ['repository' => $repository, 'team' => $team->id, 'groups' => $this->commits->byMilestone($team, $repository)] : null,
            'state' => $state,
            'timeline' => $state === 'empty' ? [...$timeline, 'milestones' => []] : $timeline,
            'extensions' => MilestoneSubmissions::ALLOWED_EXTENSIONS,
            'simulateFailures' => $this->demo->statesEnabled(),
            'academicHref' => $this->firstAcademicHref($student),
        ]);
    }

    /**
     * Step 1: validate the deliverables and store them as the team's draft. Nothing is submitted yet.
     */
    public function draft(StoreMilestoneDraftRequest $request, string $project, string $milestone): RedirectResponse
    {
        $deliverables = $request->deliverables();
        $files = collect($deliverables)->filter(fn ($deliverable) => $deliverable['kind'] === 'file')->keys()->mapWithKeys(fn ($field) => [$field => $request->file($field)])->all();
        $links = collect($deliverables)->filter(fn ($deliverable) => $deliverable['kind'] === 'link')->keys()->mapWithKeys(fn ($field) => [$field => (string) $request->validated($field)])->all();

        try {
            $this->submissions->saveDraft($request->team, $request->milestone, $request->student, $files, $links);
        } catch (PDOException $exception) {
            // A database that takes less than the 25 MB the page allows refuses the file and may drop the connection. Nothing is saved then.
            Log::error('A milestone draft could not be stored.', ['milestone' => $request->milestone->id, 'code' => $exception->getCode()]);

            return redirect()->to(route('student.milestones.index', $project).'#submit')->withInput($request->except(array_keys($files)))
                ->withErrors(collect($files)->map(fn () => 'We couldn’t store this file, so nothing was saved. Try again, or use a smaller file.')->all() ?: ['draft' => 'Nothing was saved. Try again.']);
        }

        return redirect()->to(route('student.milestones.index', $project).'#confirm');
    }

    public function discard(DiscardMilestoneDraftRequest $request, string $project, string $milestone): RedirectResponse
    {
        $this->submissions->discardDraft($request->team, $request->milestone);

        return redirect()->to(route('student.milestones.index', $project).'#submit');
    }

    /**
     * Step 2: the confirmed submission. A version is only shown as received once its files are checked (FR-60).
     */
    public function submit(SubmitMilestoneRequest $request, string $project, string $milestone): RedirectResponse
    {
        $back = route('student.milestones.index', $project);

        try {
            if ($this->demo->statesEnabled() && $request->boolean('simulate_failure')) {
                throw new RuntimeException('Simulated storage failure.');
            }
            $version = $this->submissions->submit($request->project, $request->team, $request->milestone, $request->student);
        } catch (RuntimeException $exception) {
            Log::warning('A milestone submission could not be stored.', ['project' => $request->project->id, 'milestone' => $request->milestone->id, 'error' => $exception->getMessage()]);

            return redirect()->to($back.'#confirm')->with('submission_failed', true);
        }

        if ($version === null) {
            return redirect()->to($back.'#submit')->with('submission_missing', true);
        }

        return redirect()->to($back.'#receipt')->with('submission_receipt', $version);
    }

    /**
     * Download a submitted file. Only members of the team that submitted it can (FR-08). Files are never run or
     * shown inline (FR-76).
     */
    public function file(string $project, string $milestone, string $file): Response
    {
        $student = $this->projects->viewer();
        abort_if($student === null, 403);

        $model = $this->projects->find($student, $project);
        abort_if($model === null, 404);
        $team = $this->projects->teamOf($model, $student);
        $target = $this->submissions->milestone($model, $milestone);
        abort_if($team === null || $target === null || ! ctype_digit($file), 404);

        $stored = $this->submissions->file($team, $target, (int) $file);
        abort_if($stored === null, 404);
        $content = (string) $stored->content;

        return response()->streamDownload(fn () => print ($content), $stored->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function firstAcademicHref(\App\Models\User $student): ?string
    {
        $academic = \App\Models\Project::visibleToStudent($student)->where('type', 'academic')->orderBy('id')->first();

        return $academic ? route('student.milestones.index', $academic->id) : null;
    }
}
