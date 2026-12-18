<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\RiskEstimate;
use App\Models\Submission;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\User;
use App\Support\Navigation;
use App\Support\ProfessorProjects;
use App\Support\ZinaDemoData;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The professor dashboard (FR-26): summary figures, a Needs Attention list, project cards, upcoming deadlines,
 * an activity feed and quick actions, all for the professor's own active projects.
 */
final class ProfessorDashboard
{
    public function __construct(private ZinaDemoData $demo, private ProfessorProjects $projects, private TeamService $teams, private StudentProjects $students)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(User $professor, bool $empty = false): array
    {
        $now = $this->demo->now();
        $person = ['name' => $professor->name, 'first' => $professor->first_name, 'last' => $professor->last_name, 'email' => $professor->email, 'avatar' => $professor->id % 5];
        $base = [
            'professor' => $person,
            'today' => $now->display('l, F j'),
            'greeting' => $this->demo->greeting(),
            'create_href' => Navigation::href('professor.projects.create'),
        ];

        $live = $this->projects->dashboard($professor);
        if ($empty || $live['projects']->isEmpty()) {
            return [...$base, 'summary' => 'You don’t have any projects yet.', 'stats' => [], 'attention' => [], 'projects' => [], 'deadlines' => [], 'activity' => [], 'next_step' => null];
        }

        $links = [
            'submissions' => ['href' => Navigation::href('professor.submissions.index'), 'owner' => 'Nadine', 'page' => 'Submissions'],
            'teams' => ['href' => Navigation::href('professor.teams.index'), 'owner' => 'Jana', 'page' => 'Professor Teams'],
            'notifications' => ['href' => Navigation::href('notifications'), 'owner' => 'Raghad', 'page' => 'Notifications'],
        ];

        $active = Project::whereIn('id', $live['projects']->pluck('id'))->with(['course', 'milestones', 'teams.members'])->get();
        $waiting = Submission::whereIn('status', Submission::WAITING)
            ->whereHas('milestone', fn ($milestone) => $milestone->whereIn('project_id', $active->pluck('id')))
            ->with(['team', 'milestone.project', 'versions' => fn ($versions) => $versions->latest('number')->with('submitter')])->get()
            ->sortBy(fn (Submission $submission) => $this->students->due($submission->milestone, $submission->team))->values();
        $risks = $this->risks($active);
        $atRisk = $risks->where('level', 'high')->count();
        $extensions = $this->extensions($active);
        $unassigned = $this->unassigned($active);

        $attention = [
            ...$this->waitingItems($waiting, $links['submissions']),
            ...$this->riskItems($risks->where('level', 'high')),
            ...$this->leaveItems($active, $links['teams']),
            ...$this->unassignedItems($unassigned, $links['teams']),
            ...$this->smallTeamItems($active, $links['teams']),
        ];

        $projects = $live['projects']->map(fn (array $project) => [
            ...$links['teams'],
            ...$project,
            ...$this->riskBadge($risks->filter(fn (RiskEstimate $estimate) => $estimate->team->project_id === $project['id'])),
            'extended' => $extensions[$project['id']] ?? null,
            'course' => ($project['course_code'] ?? 'No course').' · '.$project['teams'].' '.Str::plural('team', $project['teams']),
            'next' => $project['next']['name'] ?? 'No upcoming milestone',
            'next_label' => $project['next']['label'] ?? '',
            'countdown' => $project['next']['countdown'] ?? ['label' => 'Nothing due', 'tone' => 'neutral'],
        ])->all();

        $deadlines = $live['deadlines']->map(fn (array $deadline) => [
            ...$deadline,
            'day' => $deadline['due']->format('j'),
            'month' => $deadline['due']->format('M'),
            'when' => $deadline['due']->display('D, M j · g:i A'),
            'countdown' => $this->demo->countdown($deadline['due']),
        ])->values()->all();

        $projectCount = count($projects);
        $needsYou = collect($attention)->whereIn('priority', ['Due soon', 'Waiting on you'])->count();
        $dueSoon = $waiting->filter(fn (Submission $submission) => $this->students->due($submission->milestone, $submission->team)?->lessThanOrEqualTo($now->addDays(3)))->count();
        $unassignedCount = $unassigned->sum(fn (array $row) => $row['students']->count());

        return [
            ...$base,
            'summary' => $projectCount.' supervised '.Str::plural('project', $projectCount).' across '.$live['teams'].' '.Str::plural('team', $live['teams']).". {$needsYou} ".($needsYou === 1 ? 'item needs' : 'items need').' you today.',
            'stats' => [
                ['label' => 'Active projects', 'value' => $projectCount, 'note' => 'Across '.$live['courses'].' '.Str::plural('course', $live['courses']), 'icon' => 'folder', 'tone' => ''],
                ['label' => 'Teams', 'value' => $live['teams'], 'note' => $unassignedCount ? $unassignedCount.' '.Str::plural('student', $unassignedCount).' unassigned' : 'Every student has a team', 'icon' => 'users', 'tone' => 'success'],
                ['label' => 'Waiting for review', 'value' => $waiting->count(), 'note' => $dueSoon ? $dueSoon.' due in the next 3 days' : 'Nothing due in the next 3 days', 'icon' => 'check', 'tone' => 'review'],
                ['label' => 'At-risk teams', 'value' => $atRisk, 'note' => match (true) {
                    $atRisk > 0 => ($atRisk === 1 ? 'Needs' : 'Need').' attention',
                    $risks->isEmpty() => 'No estimates yet. Refresh them in Risk Radar',
                    default => 'No team is at high risk',
                }, 'icon' => 'chart', 'tone' => 'danger'],
            ],
            'next_step' => $this->nextStep($waiting, $attention),
            // With nothing waiting for review, the first item is already shown as the next step.
            'attention' => $waiting->isEmpty() ? array_slice($attention, 1) : $attention,
            'projects' => $projects,
            'deadlines' => $deadlines,
            'activity' => $this->activity($active),
            'notifications_href' => $links['notifications']['href'],
        ];
    }

    /**
     * The one thing to do first: the waiting submission that closes soonest, or else the top attention item.
     *
     * @param  Collection<int, Submission>  $waiting
     * @param  list<array<string, mixed>>  $attention
     * @return array{title: string, detail: string, cta: string, href: string}|null
     */
    private function nextStep(Collection $waiting, array $attention): ?array
    {
        if ($submission = $waiting->first()) {
            $sent = $submission->versions->first()?->created_at->diffForHumans($this->demo->now(), ['syntax' => \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW]);

            return [
                'title' => 'Review '.$submission->team->name.'’s '.MilestoneSubmissions::code($submission->milestone).' submission',
                'detail' => $submission->milestone->project->title.($sent ? ' · submitted '.$sent : '').' · '.$waiting->count().' '.Str::plural('submission', $waiting->count()).' waiting',
                'cta' => 'Open submission',
                'href' => route('professor.submissions.show', $submission),
            ];
        }

        $first = $attention[0] ?? null;

        return $first ? ['title' => $first['title'], 'detail' => $first['meta'], 'cta' => $first['action'], 'href' => $first['href']] : null;
    }

    /**
     * Each team's latest risk estimate from Risk Radar, when there was enough data for one (FR-84).
     *
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, RiskEstimate>
     */
    private function risks(Collection $projects): Collection
    {
        return RiskEstimate::whereHas('team', fn ($team) => $team->whereIn('project_id', $projects->pluck('id')))
            ->with(['team.project', 'milestone'])->orderBy('updated_at')->orderBy('id')->get()
            ->keyBy('team_id')->where('state', 'available')->values();
    }

    /**
     * A project shows the level of its team most at risk, and why.
     *
     * @param  Collection<int, RiskEstimate>  $estimates
     * @return array{risk: string, risk_tone: string, reason: string}
     */
    private function riskBadge(Collection $estimates): array
    {
        $top = $estimates->sortByDesc('probability')->first();
        if (! $top) {
            return ['risk' => 'Not enough data', 'risk_tone' => 'neutral', 'reason' => 'Risk shows once Risk Radar has enough activity'];
        }
        $why = $this->why($top);

        return [
            'risk' => ucfirst($top->level),
            'risk_tone' => ['high' => 'danger', 'medium' => 'warning', 'low' => 'success'][$top->level] ?? 'neutral',
            'reason' => $top->level === 'low' ? 'No team is at high risk' : $top->team->name.' is the most at risk'.($why ? ': '.$why : ''),
        ];
    }

    /** The strongest reason behind an estimate, in plain words. */
    private function why(RiskEstimate $estimate): string
    {
        $signals = $estimate->signals ?? [];
        $top = collect($estimate->factors ?? [])->filter(fn ($factor) => is_array($factor) && ($factor['log_odds_contribution'] ?? 0) > 0)
            ->sortByDesc('log_odds_contribution')->first()['feature'] ?? null;
        $count = (int) ($signals[$top] ?? 0);

        return match ($top) {
            'overdue_tasks' => $count ? $count.' overdue '.Str::plural('task', $count) : '',
            'unresolved_blockers' => $count ? $count.' unresolved '.Str::plural('blocker', $count) : '',
            'remaining_days' => 'little time left before '.($estimate->milestone?->name ?? 'the deadline'),
            'progress' => round(($signals['progress'] ?? 0) * 100).'% of tasks done',
            'recent_activity' => 'little recent activity',
            default => '',
        };
    }

    /**
     * @param  Collection<int, RiskEstimate>  $estimates
     * @return list<array<string, mixed>>
     */
    private function riskItems(Collection $estimates): array
    {
        return $estimates->sortByDesc('probability')->map(fn (RiskEstimate $estimate) => [
            'href' => Navigation::href('professor.risk-radar.index'), 'owner' => 'Nadine', 'page' => 'Risk Radar',
            'tone' => 'danger',
            'priority' => 'At risk',
            'title' => $estimate->team->name.' is at high risk of missing '.($estimate->milestone?->name ?? 'its next milestone'),
            'meta' => implode(' · ', array_filter([$estimate->team->project->title, $this->why($estimate)])),
            'action' => 'See why',
        ])->values()->all();
    }

    /**
     * "Team 2 extended to Oct 20" for projects with a team extension still ahead (FR-70).
     *
     * @param  Collection<int, Project>  $projects
     * @return array<int, string>
     */
    private function extensions(Collection $projects): array
    {
        return TeamDeadline::whereHas('team', fn ($team) => $team->whereIn('project_id', $projects->pluck('id')))
            ->where('due_at', '>', $this->demo->now())->with('team')->orderBy('due_at')->get()
            ->groupBy(fn (TeamDeadline $deadline) => $deadline->team->project_id)
            ->map(fn (Collection $deadlines) => $deadlines->count() === 1
                ? $deadlines->first()->team->name.' extended to '.$deadlines->first()->due_at->display('M j')
                : $deadlines->count().' extensions')->all();
    }

    /**
     * @param  Collection<int, Submission>  $waiting
     * @param  array<string, string>  $link
     * @return list<array<string, mixed>>
     */
    private function waitingItems(Collection $waiting, array $link): array
    {
        return $waiting->map(function (Submission $submission) use ($link) {
            $milestone = $submission->milestone;
            $latest = $submission->versions->first();
            $code = MilestoneSubmissions::code($milestone);
            $resubmitted = ($latest?->number ?? 1) > 1;
            $due = $this->students->due($milestone, $submission->team);

            return [
                ...$link,
                'href' => route('professor.submissions.show', $submission),
                'tone' => 'danger',
                'priority' => 'Due soon',
                'title' => $submission->team->name.' '.($resubmitted ? 'resubmitted' : 'submitted').' '.$code.' '.$milestone->name,
                'meta' => $milestone->project->title.($latest ? ' · version '.$latest->number.' by '.($latest->submitter?->name ?? 'the leader') : '').($due ? ' · '.$code.' closes '.$due->display('M j') : ''),
                'action' => 'Review',
            ];
        })->all();
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @param  array<string, string>  $link
     * @return list<array<string, mixed>>
     */
    private function leaveItems(Collection $projects, array $link): array
    {
        return LeaveRequest::where('status', 'pending')->whereHas('user')->whereHas('team', fn ($team) => $team->whereIn('project_id', $projects->pluck('id')))
            ->with(['user', 'team.project'])->oldest('id')->get()
            ->map(fn (LeaveRequest $leave) => [
                ...$link,
                'tone' => 'warning',
                'priority' => 'Waiting on you',
                'title' => $leave->user->name.' asked to leave '.$leave->team->name,
                'meta' => $leave->team->project->title.' · “'.Str::limit($leave->reason, 60).'”',
                'action' => 'Decide',
            ])->all();
    }

    /**
     * Students on a course roster with no team once formation has closed (FR-38).
     *
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, array{project: Project, students: Collection<int, User>}>
     */
    private function unassigned(Collection $projects): Collection
    {
        return $projects->filter(fn (Project $project) => $project->course_id && ! $this->teams->isForming($project))
            ->map(function (Project $project) {
                $placed = $project->teams->flatMap(fn (Team $team) => $team->members->modelKeys());
                $students = $project->students()->whereNotIn('users.id', $placed)->orderBy('name')->get();

                return ['project' => $project, 'students' => $students];
            })
            ->filter(fn (array $row) => $row['students']->isNotEmpty())->values();
    }

    /**
     * @param  Collection<int, array{project: Project, students: Collection<int, User>}>  $unassigned
     * @param  array<string, string>  $link
     * @return list<array<string, mixed>>
     */
    private function unassignedItems(Collection $unassigned, array $link): array
    {
        return $unassigned->map(function (array $row) use ($link) {
            $names = $row['students']->pluck('name');
            $who = $names->count() <= 2 ? $names->join(' and ') : $names->take(2)->join(', ').' and '.($names->count() - 2).' more';

            return [
                ...$link,
                'tone' => 'warning',
                'priority' => 'Waiting on you',
                'title' => $who.' '.($names->count() === 1 ? 'is' : 'are').' unassigned',
                'meta' => $row['project']->title.' · formation closed in '.($row['project']->leftover_mode === 'manual' ? 'Manual mode' : 'Auto mode, with no open seats'),
                'action' => 'Place students',
            ];
        })->all();
    }

    /**
     * FR-44: teams below the minimum are flagged, not blocked.
     *
     * @param  Collection<int, Project>  $projects
     * @param  array<string, string>  $link
     * @return list<array<string, mixed>>
     */
    private function smallTeamItems(Collection $projects, array $link): array
    {
        $items = [];
        foreach ($projects as $project) {
            if ($this->teams->isForming($project) || ! $project->team_min) {
                continue;
            }
            foreach ($project->teams as $team) {
                $size = $team->members->count();
                if ($size > 0 && $size < $project->team_min) {
                    $items[] = [...$link, 'tone' => 'review', 'priority' => 'Watch', 'title' => $team->name.' has '.$size.' '.Str::plural('member', $size).', below the minimum of '.$project->team_min, 'meta' => $project->title, 'action' => 'Inspect'];
                }
            }
        }

        return $items;
    }

    /**
     * The latest things that happened on the professor's projects, from the audit log.
     *
     * @param  Collection<int, Project>  $projects
     * @return list<array<string, mixed>>
     */
    private function activity(Collection $projects): array
    {
        $titles = $projects->pluck('title', 'id');
        $now = $this->demo->now();

        return AuditLog::with('actor')->whereIn('details->project_id', $titles->keys()->all())->whereNotNull('details->text')
            ->latest('created_at')->latest('id')->limit(6)->get()
            ->map(fn (AuditLog $entry) => [
                'who' => $entry->actor?->name ?? 'Someone',
                'text' => $entry->details['text'],
                'meta' => implode(' · ', array_filter([$entry->details['team'] ?? null, $titles[$entry->details['project_id']], $entry->created_at->diffForHumans($now, ['syntax' => \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW])])),
                'avatar' => ($entry->actor_id ?? 0) % 5,
            ])->values()->all();
    }
}
