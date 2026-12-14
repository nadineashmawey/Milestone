<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CourseEnrollment;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Submission;
use App\Models\TeamMember;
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
    public function __construct(private ZinaDemoData $demo, private ProfessorProjects $projects, private TeamService $teams)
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
            'today' => $now->format('l, F j'),
            'greeting' => $this->demo->greeting(),
            'create_href' => Navigation::href('professor.projects.create'),
        ];

        $live = $this->projects->dashboard($professor);
        if ($empty || $live['projects']->isEmpty()) {
            return [...$base, 'summary' => 'You don’t have any projects yet.', 'stats' => [], 'attention' => [], 'projects' => [], 'deadlines' => [], 'activity' => []];
        }

        $links = [
            'submissions' => ['href' => Navigation::href('professor.submissions.index'), 'owner' => 'Nadine', 'page' => 'Submissions'],
            'teams' => ['href' => Navigation::href('professor.teams.index'), 'owner' => 'Jana', 'page' => 'Professor Teams'],
            'notifications' => ['href' => Navigation::href('notifications'), 'owner' => 'Raghad', 'page' => 'Notifications'],
        ];

        $active = Project::whereIn('id', $live['projects']->pluck('id'))->with(['course', 'milestones', 'teams'])->get();
        $waiting = Submission::whereIn('status', Submission::WAITING)
            ->whereHas('milestone', fn ($milestone) => $milestone->whereIn('project_id', $active->pluck('id')))
            ->with(['team', 'milestone.project', 'versions.submitter'])->get()
            ->sortBy(fn (Submission $submission) => $submission->milestone->due_at)->values();
        $unassigned = $this->unassigned($active);

        $attention = [
            ...$this->waitingItems($waiting, $links['submissions']),
            ...$this->leaveItems($active, $links['teams']),
            ...$this->unassignedItems($unassigned, $links['teams']),
            ...$this->smallTeamItems($active, $links['teams']),
        ];

        $unknownRisk = ['risk' => 'Not enough data', 'risk_tone' => 'neutral', 'reason' => 'Risk shows once Risk Radar has enough activity', 'extended' => null];
        $projects = $live['projects']->map(fn (array $project) => [
            ...$links['teams'],
            ...$project,
            ...$unknownRisk,
            'course' => ($project['course_code'] ?? 'No course').' · '.$project['teams'].' '.Str::plural('team', $project['teams']),
            'next' => $project['next']['name'] ?? 'No upcoming milestone',
            'next_label' => $project['next']['label'] ?? '',
            'countdown' => $project['next']['countdown'] ?? ['label' => 'Nothing due', 'tone' => 'neutral'],
        ])->all();

        $deadlines = $live['deadlines']->map(fn (array $deadline) => [
            ...$deadline,
            'day' => $deadline['due']->format('j'),
            'month' => $deadline['due']->format('M'),
            'when' => $deadline['due']->format('D, M j · g:i A'),
            'countdown' => $this->demo->countdown($deadline['due']),
        ])->values()->all();

        $projectCount = count($projects);
        $needsYou = collect($attention)->whereIn('priority', ['Due soon', 'Waiting on you'])->count();
        $dueSoon = $waiting->filter(fn (Submission $submission) => $submission->milestone->due_at?->lessThanOrEqualTo($now->addDays(3)))->count();
        $unassignedCount = $unassigned->sum(fn (array $row) => $row['students']->count());

        return [
            ...$base,
            'summary' => $projectCount.' supervised '.Str::plural('project', $projectCount).' across '.$live['teams'].' '.Str::plural('team', $live['teams']).". {$needsYou} ".($needsYou === 1 ? 'item needs' : 'items need').' you today.',
            'stats' => [
                ['label' => 'Active projects', 'value' => $projectCount, 'note' => 'Across '.$live['courses'].' '.Str::plural('course', $live['courses']), 'icon' => 'folder', 'tone' => ''],
                ['label' => 'Teams', 'value' => $live['teams'], 'note' => $unassignedCount ? $unassignedCount.' '.Str::plural('student', $unassignedCount).' unassigned' : 'Every student has a team', 'icon' => 'users', 'tone' => 'success'],
                ['label' => 'Waiting for review', 'value' => $waiting->count(), 'note' => $dueSoon ? $dueSoon.' due in the next 3 days' : 'Nothing due in the next 3 days', 'icon' => 'check', 'tone' => 'review'],
                ['label' => 'At-risk projects', 'value' => 0, 'note' => 'Risk estimates appear once Risk Radar is connected', 'icon' => 'chart', 'tone' => 'danger'],
            ],
            'attention' => $attention,
            'projects' => $projects,
            'deadlines' => $deadlines,
            'activity' => $this->activity($active),
            'notifications_href' => $links['notifications']['href'],
        ];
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

            return [
                ...$link,
                'tone' => 'danger',
                'priority' => 'Due soon',
                'title' => $submission->team->name.' '.($resubmitted ? 'resubmitted' : 'submitted').' '.$code.' '.$milestone->name,
                'meta' => $milestone->project->title.($latest ? ' · version '.$latest->number.' by '.($latest->submitter?->name ?? 'the leader') : '').($milestone->due_at ? ' · '.$code.' closes '.$milestone->due_at->format('M j') : ''),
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
        return LeaveRequest::where('status', 'pending')->whereHas('team', fn ($team) => $team->whereIn('project_id', $projects->pluck('id')))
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
                $placed = TeamMember::where('status', 'active')->whereIn('team_id', $project->teams->pluck('id'))->pluck('user_id');
                $students = User::whereIn('id', CourseEnrollment::where('course_id', $project->course_id)->pluck('user_id'))->whereNotIn('id', $placed)->orderBy('name')->get();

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
            $counts = TeamMember::where('status', 'active')->whereIn('team_id', $project->teams->pluck('id'))->selectRaw('team_id, count(*) as members')->groupBy('team_id')->pluck('members', 'team_id');
            foreach ($project->teams as $team) {
                $size = (int) ($counts[$team->id] ?? 0);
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
