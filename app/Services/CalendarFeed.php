<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\PersonalReminder;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamDeadline;
use App\Models\User;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * FR-73: what belongs on someone's calendar. Milestones and tasks come from the projects they can open and can't be
 * changed here; only their own reminders can. An extended milestone shows on the team's new date (FR-71).
 */
final class CalendarFeed
{
    public function __construct(private TaWork $taWork)
    {
    }

    /** @return Collection<int, array{at: CarbonImmutable, kind: string, title: string, project: string|null, href: string|null, badge: string|null, id: int|null}> */
    public function between(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $student = Navigation::normalise((string) $user->role) === 'student';
        $projects = $this->projects($user)->keyBy('id');
        $teams = Team::whereIn('project_id', $projects->keys())
            ->when($student, fn ($query) => $query->whereHas('members', fn ($member) => $member->where('users.id', $user->id)))->get()->keyBy('id');

        return $this->milestones($user, $projects, $teams, $student)
            ->concat($this->tasks($user, $projects, $teams, $student, $from, $to))
            ->concat(PersonalReminder::where('user_id', $user->id)->whereBetween('remind_at', [$from, $to])->get()
                ->map(fn (PersonalReminder $reminder) => $this->event($reminder->remind_at, 'reminder', $reminder->title, null, null, null, $reminder->id)))
            ->filter(fn (array $event) => $event['at']->betweenIncluded($from, $to))
            ->sortBy(fn (array $event) => $event['at']->timestamp)->values();
    }

    /** @return Collection<int, Project> */
    private function projects(User $user): Collection
    {
        return match (Navigation::normalise((string) $user->role)) {
            'professor' => Project::ownedBy($user)->where('type', 'academic')->where('status', 'active')->with('milestones')->get(),
            'ta' => $this->taWork->projects($user)->where('status', 'active'),
            'student' => Project::visibleToStudent($user)->where('status', 'active')->with('milestones')->get(),
            default => collect(),
        };
    }

    private function milestones(User $user, Collection $projects, Collection $teams, bool $student): Collection
    {
        $events = collect();
        $moved = TeamDeadline::whereIn('team_id', $teams->keys())->get()->groupBy('milestone_id');
        $href = fn (Project $project) => match (Navigation::normalise((string) $user->role)) {
            'professor' => route('professor.projects.show', $project->id),
            'ta' => route('work.board', $project->id),
            default => route('student.milestones.index', $project->id),
        };
        foreach ($projects as $project) {
            foreach ($project->milestones as $milestone) {
                /** @var Milestone $milestone */
                $extensions = $moved->get($milestone->id, collect())->filter(fn ($deadline) => $milestone->due_at && ! $deadline->due_at->equalTo($milestone->due_at));
                // A student has one date: their team's. Staff see the class date, then each extended team on its own.
                if ($milestone->due_at && ! ($student && $extensions->isNotEmpty())) {
                    $events->push($this->event($milestone->due_at, 'milestone', $milestone->name, $project->title, $href($project)));
                }
                foreach ($extensions as $deadline) {
                    $events->push($this->event($deadline->due_at, 'milestone', $milestone->name.($student ? '' : ' · '.$teams[$deadline->team_id]->name), $project->title, $href($project),
                        'Extended from '.$milestone->due_at->display('M j')));
                }
            }
        }

        return $events;
    }

    private function tasks(User $user, Collection $projects, Collection $teams, bool $student, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Task::whereIn('team_id', $teams->keys())->where('status', '!=', 'done')->whereBetween('due_at', [$from, $to])
            // Students see their own tasks; staff see the official ones they set.
            ->when($student, fn ($query) => $query->where('assignee_id', $user->id), fn ($query) => $query->where('official', true))->get()
            ->map(fn (Task $task) => $this->event($task->due_at, 'task', $task->title.($student ? '' : ' · '.$teams[$task->team_id]->name),
                $projects[$teams[$task->team_id]->project_id]->title, route('work.tasks.show', $task->id)));
    }

    private function event(\DateTimeInterface $at, string $kind, string $title, ?string $project, ?string $href, ?string $badge = null, ?int $id = null): array
    {
        return ['at' => CarbonImmutable::instance($at), 'kind' => $kind, 'title' => $title, 'project' => $project, 'href' => $href, 'badge' => $badge, 'id' => $id];
    }
}
