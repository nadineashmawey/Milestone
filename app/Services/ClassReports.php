<?php

namespace App\Services;

use App\Models\Blocker;
use App\Models\DeadlineChange;
use App\Models\GithubRepository;
use App\Models\Project;
use App\Models\RiskEstimate;
use App\Models\Submission;
use App\Models\SubmissionVersion;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * FR-32 and FR-100: a professor's reports, as a table the page, the CSV and the PDF all share.
 * Every query starts from the professor's own projects, so a filter can never reach anyone else's.
 */
final class ClassReports
{
    public const REPORTS = [
        'progress' => ['Class progress', 'How far each team is: tasks, milestones, blockers and the last activity.'],
        'contributions' => ['Contribution per student', 'Each kind of evidence on its own. It isn’t a score and it never sets a grade.'],
        'timeline' => ['Submission timeline', 'Every version teams submitted, against the team’s own deadline.'],
        'grades' => ['Grades', 'Released grades per student, with any adjustment.'],
        'submissions' => ['Submission status', 'Where each team’s submission stands.'],
        'extensions' => ['Deadline extensions', 'Every extension you approved, with its reason.'],
        'risk' => ['Risk estimates', 'The latest estimate for each team. An estimate is never a final decision.'],
    ];

    public function __construct(private ContributionEvidence $evidence, private TaskBoard $board)
    {
    }

    /**
     * @param  array{project?: int|string|null, team?: int|string|null, milestone?: int|string|null}  $filters
     * @return array{headings: list<string>, rows: Collection<int, list<string|int|float|null>>}
     */
    public function build(User $professor, string $report, array $filters = []): array
    {
        $projects = Project::ownedBy($professor)->where('type', 'academic')->where('status', '!=', 'draft')
            ->when($filters['project'] ?? null, fn ($query, $id) => $query->whereKey($id))->with('milestones')->get()->keyBy('id');
        $teams = Team::whereIn('project_id', $projects->keys())->when($filters['team'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->with('members')->orderBy('project_id')->orderBy('id')->get()
            ->each(fn (Team $team) => $team->setRelation('project', $projects[$team->project_id]))->keyBy('id');

        return $this->{$report}($teams, ($filters['milestone'] ?? null) ? (int) $filters['milestone'] : null);
    }

    private function progress(Collection $teams): array
    {
        $now = $this->board->now();
        $tasks = Task::whereIn('team_id', $teams->keys())->get(['id', 'team_id', 'status', 'due_at', 'updated_at'])->groupBy('team_id');
        $blockers = Blocker::whereIn('team_id', $teams->keys())->where('status', '!=', 'resolved')->selectRaw('team_id, COUNT(*) AS total')->groupBy('team_id')->pluck('total', 'team_id');
        $submissions = Submission::whereIn('team_id', $teams->keys())->get()->groupBy('team_id');
        $comments = TaskComment::join('tasks', 'tasks.id', '=', 'task_comments.task_id')->whereIn('tasks.team_id', $teams->keys())
            ->selectRaw('tasks.team_id, MAX(task_comments.created_at) AS latest')->groupBy('tasks.team_id')->pluck('latest', 'team_id');

        return [
            'headings' => ['Project', 'Team', 'Members', 'Tasks done', 'Tasks', 'Progress', 'Overdue', 'Open blockers', 'Milestones submitted', 'Last activity'],
            'rows' => $teams->map(function (Team $team) use ($tasks, $blockers, $submissions, $comments, $now) {
                $mine = $tasks->get($team->id, collect());
                $done = $mine->where('status', 'done')->count();
                $handedIn = $submissions->get($team->id, collect());
                $latest = collect([$mine->max('updated_at'), $handedIn->max('updated_at'), $comments[$team->id] ?? null])->filter()->map(fn ($at) => (string) $at)->max();

                return [$team->project->title, $team->name, $team->members->count(), $done, $mine->count(),
                    $mine->isEmpty() ? '0%' : round($done / $mine->count() * 100).'%',
                    $mine->filter(fn (Task $task) => $task->isOverdue($now))->count(), (int) ($blockers[$team->id] ?? 0),
                    $handedIn->count().' of '.$team->project->milestones->count(), $latest ? substr($latest, 0, 10) : 'None yet'];
            })->values(),
        ];
    }

    private function contributions(Collection $teams): array
    {
        $evidence = $this->evidence->forTeams($teams->values());
        $people = User::whereIn('id', collect($evidence)->flatMap(fn ($members) => array_keys($members))->unique())->get(['id', 'name', 'student_id'])->keyBy('id');
        $github = GithubRepository::with('contributors')->whereIn('team_id', $teams->keys())->get()->keyBy('team_id');
        $rows = collect();
        foreach ($teams as $team) {
            foreach ($evidence[$team->id] ?? [] as $userId => $counts) {
                $repository = $github->get($team->id);
                $commits = $repository?->contributors->firstWhere('user_id', $userId)?->commits;
                $rows->push([$team->project->title, $team->name, $people[$userId]->name ?? 'Deleted account', $people[$userId]->student_id ?? null,
                    $team->members->contains('id', $userId) ? 'Member' : 'Left the team',
                    $counts['completed_tasks'], $counts['submissions'], $counts['uploads'], $counts['comments'],
                    $commits === null ? 'Not shared' : $commits.($repository->isStale() ? ' (old)' : '')]);
            }
        }

        return ['headings' => ['Project', 'Team', 'Student', 'Student ID', 'Status', 'Tasks done', 'Submissions', 'Files', 'Comments', 'GitHub commits'], 'rows' => $rows];
    }

    private function timeline(Collection $teams, ?int $milestone): array
    {
        $deadlines = TeamDeadline::whereIn('team_id', $teams->keys())->get()->keyBy(fn ($row) => $row->team_id.'-'.$row->milestone_id);

        return [
            'headings' => ['Project', 'Team', 'Milestone', 'Version', 'Submitted by', 'Submitted at', 'Deadline', 'Timing'],
            'rows' => SubmissionVersion::with(['submission.milestone', 'submitter:id,name'])
                ->whereHas('submission', fn ($query) => $query->whereIn('team_id', $teams->keys())->when($milestone, fn ($query) => $query->where('milestone_id', $milestone)))
                ->orderBy('created_at')->orderBy('id')->get()
                ->map(function (SubmissionVersion $version) use ($teams, $deadlines) {
                    $team = $teams[$version->submission->team_id];
                    $due = $deadlines->get($team->id.'-'.$version->submission->milestone_id)?->due_at ?? $version->submission->milestone->due_at;

                    return [$team->project->title, $team->name, $version->submission->milestone->name, $version->number, $version->submitter?->name,
                        $version->created_at->format('Y-m-d H:i'), $due->format('Y-m-d H:i'), $version->created_at->greaterThan($due) ? 'Late' : 'On time'];
                }),
        ];
    }

    private function grades(Collection $teams, ?int $milestone): array
    {
        $rows = collect();
        $submissions = Submission::with(['milestone', 'reviews' => fn ($query) => $query->where('action', 'finalize')->latest('id')])->whereIn('team_id', $teams->keys())
            ->when($milestone, fn ($query) => $query->where('milestone_id', $milestone))->whereNotNull('finalized_at')->orderBy('team_id')->orderBy('milestone_id')->get();
        foreach ($submissions as $submission) {
            $team = $teams[$submission->team_id];
            $adjustments = $submission->reviews->first()?->adjustments ?? [];
            foreach ($team->members as $member) {
                $amount = (float) ($adjustments[$member->id]['amount'] ?? 0);
                $rows->push([$team->project->title, $team->name, $submission->milestone->name, $member->name, $member->student_id, (float) $submission->grade, $amount,
                    (float) $submission->grade + $amount, round($team->project->total_grade * $submission->milestone->weight / 100, 1), $submission->finalized_at->format('Y-m-d')]);
            }
        }

        return ['headings' => ['Project', 'Team', 'Milestone', 'Student', 'Student ID', 'Team grade', 'Adjustment', 'Student grade', 'Out of', 'Released'], 'rows' => $rows];
    }

    private function submissions(Collection $teams, ?int $milestone): array
    {
        $deadlines = TeamDeadline::whereIn('team_id', $teams->keys())->get()->keyBy(fn ($row) => $row->team_id.'-'.$row->milestone_id);

        return [
            'headings' => ['Project', 'Team', 'Milestone', 'Deadline', 'Status', 'Team grade', 'Finalized at'],
            'rows' => Submission::with('milestone')->whereIn('team_id', $teams->keys())->when($milestone, fn ($query) => $query->where('milestone_id', $milestone))->get()
                ->map(fn (Submission $submission) => [$teams[$submission->team_id]->project->title, $teams[$submission->team_id]->name, $submission->milestone->name,
                    ($deadlines->get($submission->team_id.'-'.$submission->milestone_id)?->due_at ?? $submission->milestone->due_at)->format('Y-m-d H:i'),
                    $submission->status, $submission->grade, $submission->finalized_at?->format('Y-m-d H:i')]),
        ];
    }

    private function extensions(Collection $teams, ?int $milestone): array
    {
        return [
            'headings' => ['Project', 'Team', 'Milestone', 'Original deadline', 'Previous deadline', 'New deadline', 'Reason', 'Email reference', 'Professor'],
            'rows' => DeadlineChange::with(['deadline.milestone', 'actor'])
                ->whereHas('deadline', fn ($query) => $query->whereIn('team_id', $teams->keys())->when($milestone, fn ($query) => $query->where('milestone_id', $milestone)))->get()
                ->map(fn ($change) => [$teams[$change->deadline->team_id]->project->title, $teams[$change->deadline->team_id]->name, $change->deadline->milestone->name,
                    $change->original_due_at->format('Y-m-d H:i'), $change->previous_due_at->format('Y-m-d H:i'), $change->new_due_at->format('Y-m-d H:i'),
                    $change->reason, $change->email_reference, $change->actor?->name]),
        ];
    }

    private function risk(Collection $teams, ?int $milestone): array
    {
        return [
            'headings' => ['Project', 'Team', 'Milestone', 'State', 'Risk', 'Probability', 'Model', 'Generated at'],
            'rows' => RiskEstimate::with('milestone')->whereIn('team_id', $teams->keys())->when($milestone, fn ($query) => $query->where('milestone_id', $milestone))->get()
                ->map(fn (RiskEstimate $risk) => [$teams[$risk->team_id]->project->title, $teams[$risk->team_id]->name, $risk->milestone->name,
                    $risk->state, $risk->level, $risk->probability, $risk->model_version, $risk->updated_at->format('Y-m-d H:i')]),
        ];
    }
}
