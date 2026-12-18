<?php

namespace App\Services;

use App\Models\Blocker;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\ProjectMessage;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamRequest;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Support\AcademicAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Professor Teams (FR-33, FR-39, FR-41 to FR-45): leaders, leave requests, removing or moving students with task
 * redistribution, and swapping, merging or splitting teams. Every change is audit-logged and never blocked by the
 * team minimum; the professor is warned instead (FR-44).
 */
class ProfessorTeams
{
    public function __construct(private Activity $activity, private TaskBoard $board, private TeamService $teams)
    {
    }

    public function authorize(User $professor, Project $project): void
    {
        abort_unless(AcademicAccess::owns($professor, $project), 403);
    }

    public function max(Project $project): int
    {
        return $project->team_max ?: TeamService::DEFAULT_TEAM_MAX;
    }

    public function min(Project $project): int
    {
        return $project->team_min ?: TeamService::DEFAULT_TEAM_MIN;
    }

    /** @return array<string, mixed> */
    public function page(Project $project): array
    {
        $now = $this->board->now();
        $teams = $project->teams()->with(['members', 'leader', 'tasks'])->orderBy('id')->get();
        $onTeams = $teams->flatMap->members->pluck('id');

        return [
            'project' => $project,
            'min' => $this->min($project),
            'max' => $this->max($project),
            'locked' => ! $this->teams->isForming($project),
            'deadline' => $this->teams->deadline($project),
            'teams' => $teams->map(function (Team $team) use ($now, $project) {
                $tasks = $team->tasks;
                $done = $tasks->where('status', 'done')->count();
                $overdue = $tasks->filter(fn (Task $task) => $task->isOverdue($now))->count();
                $size = $team->members->count();

                return [
                    'model' => $team,
                    'progress' => $tasks->count() ? (int) round($done / $tasks->count() * 100) : 0,
                    'open' => $tasks->where('status', '!=', 'done')->count(),
                    'overdue' => $overdue,
                    'blockers' => $team->blockers()->where('status', '!=', 'resolved')->count(),
                    'small' => $size > 0 && $size < $this->min($project),
                    'full' => $size >= $this->max($project),
                    'tone' => $overdue > 1 ? 'danger' : ($overdue === 1 || ($size > 0 && $size < $this->min($project)) ? 'warning' : 'success'),
                    'workload' => $team->members->mapWithKeys(fn (User $member) => [$member->id => $tasks->where('assignee_id', $member->id)->where('status', '!=', 'done')->count()]),
                ];
            }),
            'unassigned' => $project->students()->whereNotIn('users.id', $onTeams)->orderBy('name')->get(),
            'taIssues' => \App\Models\TaIssue::with(['reporter', 'team', 'comments.author'])->where('project_id', $project->id)->orderByRaw("case status when 'resolved' then 1 else 0 end")->latest()->get(),
            'leaves' => LeaveRequest::with(['user', 'team'])->whereIn('team_id', $teams->pluck('id'))->where('status', 'pending')->oldest('id')->get(),
        ];
    }

    /** FR-39: the professor assigns or replaces a leader. There is no vote. */
    public function setLeader(User $professor, Team $team, int $userId): string
    {
        $project = $team->project;
        $this->authorize($professor, $project);
        $leader = $team->members()->where('users.id', $userId)->first();
        if (! $leader) {
            throw ValidationException::withMessages(['leader' => 'Pick someone on '.$team->name.'.']);
        }
        $before = $team->leader_id;
        $team->forceFill(['leader_id' => $leader->id, 'leader_assigned_by' => $professor->id])->save();
        $this->audit($professor, 'team.leader', $team, ['from' => $before, 'to' => $leader->id], 'made '.$leader->name.' the leader of '.$team->name);
        $this->tellTeam($team, $leader->name.' is now the leader of '.$team->name.' on '.$project->title.'.');

        return $leader->name.' now leads '.$team->name.'.';
    }

    /** FR-41: the default name is Team N; the professor may rename it. */
    public function rename(User $professor, Team $team, string $name): string
    {
        $this->authorize($professor, $team->project);
        $name = trim($name);
        if ($team->project->teams()->where('id', '!=', $team->id)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'Another team already uses that name.']);
        }
        $before = $team->name;
        $team->update(['name' => $name]);
        $this->audit($professor, 'team.renamed', $team, ['from' => $before, 'to' => $name], 'renamed '.$before.' to '.$name);

        return $before.' is now '.$name.'.';
    }

    /**
     * FR-43: take a student off a team. Their open tasks go to the teammate with the lightest workload; finished
     * work stays credited to them. Returns the confirmation with any warning (FR-44).
     */
    public function remove(User $professor, Team $team, User $student, ?Team $to = null, string $why = 'removed'): string
    {
        $project = $team->project;
        $this->authorize($professor, $project);
        abort_unless($team->members()->where('users.id', $student->id)->exists(), 404);
        if ($to) {
            abort_unless($to->project_id === $project->id && $to->id !== $team->id, 422);
            if ($to->members()->count() >= $this->max($project)) {
                throw ValidationException::withMessages(['team_id' => $to->name.' is full ('.$this->max($project).' students).']);
            }
        }

        return DB::transaction(function () use ($professor, $team, $student, $to, $project, $why) {
            $moved = $this->detach($team, $student);
            if ($to) {
                $to->members()->syncWithoutDetaching([$student->id]);
                if (! $to->leader_id) {
                    $to->forceFill(['leader_id' => $student->id, 'leader_assigned_by' => $professor->id])->save();
                }
            }
            $text = $to ? 'moved '.$student->name.' from '.$team->name.' to '.$to->name : ($why === 'left' ? 'approved '.$student->name.'’s request to leave '.$team->name : 'removed '.$student->name.' from '.$team->name);
            $this->audit($professor, $to ? 'team.member_moved' : 'team.member_removed', $team, ['student_id' => $student->id, 'to_team_id' => $to?->id, 'tasks_reassigned' => $moved], $text);

            $student->notify(new AcademicUpdate($to
                ? $professor->name.' moved you from '.$team->name.' to '.$to->name.' on '.$project->title.'.'
                : ($why === 'left' ? $professor->name.' approved your request to leave '.$team->name.' on '.$project->title.'.' : $professor->name.' removed you from '.$team->name.' on '.$project->title.'. Your finished work stays credited to you.'),
                route('student.team.show', $project->id), 'team_requests'));
            $this->tellTeam($team, $student->name.' is no longer on '.$team->name.'.'.($moved ? ' '.$moved.' open '.str('task')->plural($moved).' went to the teammate with the lightest workload; the leader can change that.' : ''));
            if ($to) {
                $this->tellTeam($to, $student->name.' joined '.$to->name.'.', $student);
            }

            return ucfirst($text).'.'.($moved ? ' '.$moved.' open '.str('task')->plural($moved).' reassigned.' : '').$this->warning($team);
        });
    }

    /** FR-45: two students trade places. */
    public function swap(User $professor, User $first, User $second, Project $project): string
    {
        $this->authorize($professor, $project);
        $a = $project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $first->id))->firstOrFail();
        $b = $project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $second->id))->firstOrFail();
        if ($a->id === $b->id) {
            throw ValidationException::withMessages(['second' => 'Pick students on two different teams.']);
        }

        return DB::transaction(function () use ($professor, $first, $second, $a, $b, $project) {
            $this->detach($a, $first);
            $this->detach($b, $second);
            $a->members()->syncWithoutDetaching([$second->id]);
            $b->members()->syncWithoutDetaching([$first->id]);
            foreach ([$a, $b] as $team) {
                if (! $team->leader_id) {
                    $team->forceFill(['leader_id' => $team->members()->value('users.id'), 'leader_assigned_by' => $professor->id])->save();
                }
            }
            $this->audit($professor, 'team.swap', $a, ['first' => $first->id, 'second' => $second->id, 'team_a' => $a->id, 'team_b' => $b->id], 'swapped '.$first->name.' ('.$a->name.') with '.$second->name.' ('.$b->name.')');
            $this->tellTeam($a, $first->name.' and '.$second->name.' swapped teams: '.$second->name.' joined '.$a->name.'.');
            $this->tellTeam($b, $first->name.' and '.$second->name.' swapped teams: '.$first->name.' joined '.$b->name.'.');

            return $first->name.' and '.$second->name.' swapped teams.';
        });
    }

    /** FR-45: every member, task, blocker and chat message of the second team joins the first. */
    public function merge(User $professor, Team $into, Team $from): string
    {
        $project = $into->project;
        $this->authorize($professor, $project);
        abort_unless($from->project_id === $project->id && $from->id !== $into->id, 422);
        $total = $into->members()->count() + $from->members()->count();
        if ($total > $this->max($project)) {
            throw ValidationException::withMessages(['from' => 'Together they’d have '.$total.' students, more than the maximum of '.$this->max($project).'.']);
        }
        if ($from->submissions()->exists()) {
            throw ValidationException::withMessages(['from' => $from->name.' already submitted milestone work, so it can’t be merged. Move its students one by one instead.']);
        }

        return DB::transaction(function () use ($professor, $into, $from, $project) {
            $ids = $from->members()->pluck('users.id');
            $into->members()->syncWithoutDetaching($ids->all());
            Task::where('team_id', $from->id)->update(['team_id' => $into->id]);
            Blocker::where('team_id', $from->id)->update(['team_id' => $into->id]);
            ProjectMessage::where('team_id', $from->id)->update(['team_id' => $into->id]);
            LeaveRequest::where('team_id', $from->id)->update(['team_id' => $into->id]);
            $from->members()->detach();
            $this->audit($professor, 'team.merged', $into, ['from_team_id' => $from->id, 'from_name' => $from->name, 'students' => $ids->all()], 'merged '.$from->name.' into '.$into->name);
            $name = $from->name;
            $from->delete();
            $this->tellTeam($into, $name.' merged into '.$into->name.' on '.$project->title.'. '.$into->leader?->name.' leads the team.');

            return $name.' merged into '.$into->name.'.'.$this->warning($into);
        });
    }

    /**
     * FR-45: move the chosen students into a new team. Their open tasks move with them.
     *
     * @param  list<int>  $studentIds
     */
    public function split(User $professor, Team $team, array $studentIds): string
    {
        $project = $team->project;
        $this->authorize($professor, $project);
        $students = $team->members()->whereIn('users.id', $studentIds)->get();
        if ($students->isEmpty() || $students->count() >= $team->members()->count()) {
            throw ValidationException::withMessages(['students' => 'Pick some, but not all, of '.$team->name.'’s students.']);
        }

        return DB::transaction(function () use ($professor, $team, $students, $project) {
            $number = $project->teams()->count() + 1;
            while ($project->teams()->where('name', 'Team '.$number)->exists()) {
                $number++;
            }
            $new = $project->teams()->create(['name' => 'Team '.$number]);
            $new->members()->sync($students->pluck('id')->all());
            $team->members()->detach($students->pluck('id')->all());
            Task::where('team_id', $team->id)->whereIn('assignee_id', $students->pluck('id'))->where('status', '!=', 'done')->update(['team_id' => $new->id, 'parent_id' => null]);
            $leaderLeft = $students->contains('id', $team->leader_id);
            $new->forceFill(['leader_id' => $leaderLeft ? $team->leader_id : $students->first()->id, 'leader_assigned_by' => $professor->id])->save();
            if ($leaderLeft) {
                $team->forceFill(['leader_id' => $team->members()->value('users.id'), 'leader_assigned_by' => $professor->id])->save();
            }
            $this->audit($professor, 'team.split', $team, ['new_team_id' => $new->id, 'students' => $students->pluck('id')->all()], 'split '.$students->pluck('name')->join(', ', ' and ').' from '.$team->name.' into '.$new->name);
            $this->tellTeam($team, $students->pluck('name')->join(', ', ' and ').' moved to the new '.$new->name.'.');
            $this->tellTeam($new, 'You’re now on '.$new->name.' for '.$project->title.'. '.$new->leader?->name.' leads the team.');

            return $new->name.' created with '.$students->pluck('name')->join(', ', ' and ').'.'.$this->warning($team).$this->warning($new);
        });
    }

    /** Create a team for a published academic project. */
    public function createTeam(User $professor, Project $project, ?string $name = null): string
    {
        $this->authorize($professor, $project);
        abort_unless($project->type === 'academic' && $project->status === 'active', 422);

        return DB::transaction(function () use ($professor, $project, $name) {
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $name = trim($name ?? '');
            $name = $name ?: $this->teams->nextTeamName($project);
            if ($project->teams()->where('name', $name)->exists()) {
                throw ValidationException::withMessages(['name' => 'A team with this name already exists.']);
            }
            $team = $project->teams()->create(['name' => $name]);
            $this->audit($professor, 'team.created', $team, [], 'created '.$team->name);

            return $team->name.' created. You can now add students.';
        });
    }

    /** Put an unassigned student on a team (Manual mode, FR-38). */
    public function place(User $professor, Team $team, User $student): string
    {
        $project = $team->project;
        $this->authorize($professor, $project);
        abort_unless($project->students()->where('users.id', $student->id)->exists(), 422);
        if ($project->teams()->whereHas('members', fn ($q) => $q->where('users.id', $student->id))->exists()) {
            throw ValidationException::withMessages(['student_id' => $student->name.' is already on a team.']);
        }
        if ($team->members()->count() >= $this->max($project)) {
            throw ValidationException::withMessages(['team_id' => $team->name.' is full.']);
        }
        $team->members()->syncWithoutDetaching([$student->id]);
        if (! $team->leader_id) {
            $team->forceFill(['leader_id' => $student->id, 'leader_assigned_by' => $professor->id])->save();
        }
        $this->audit($professor, 'team.member_added', $team, ['student_id' => $student->id], 'added '.$student->name.' to '.$team->name);
        $student->notify(new AcademicUpdate($professor->name.' placed you on '.$team->name.' for '.$project->title.'.', route('student.team.show', $project->id), 'team_requests'));
        $this->tellTeam($team, $student->name.' joined '.$team->name.'.', $student);

        return $student->name.' added to '.$team->name.'.';
    }

    /** FR-38: put every unassigned student in a team with space, at random. */
    public function autoPlace(User $professor, Project $project): string
    {
        $this->authorize($professor, $project);

        return DB::transaction(function () use ($professor, $project) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $waiting = $this->page($project)['unassigned'];
            $before = $project->teams()->pluck('id');
            $pairs = $this->teams->placements($project, $waiting);
            foreach ($pairs->pluck(1)->unique('id')->whereNotIn('id', $before) as $team) {
                $this->audit($professor, 'team.created', $team, [], 'created '.$team->name);
            }
            foreach ($pairs as [$student, $team]) {
                $this->place($professor, $team->withoutRelations(), $student);
            }
            $placed = $pairs->count();
            $left = $waiting->count() - $placed;

            return $placed.' '.str('student')->plural($placed).' placed.'.($left ? ' '.$left.' still '.($left === 1 ? 'needs' : 'need').' a team: there’s no space, and too few are left for a new team of at least '.$this->min($project).'.' : '');
        });
    }

    /** FR-42: the professor approves or rejects a leave request. */
    public function decideLeave(User $professor, LeaveRequest $leave, bool $approve, ?int $toTeam = null): string
    {
        $team = $leave->team;
        $this->authorize($professor, $team->project);
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['decision' => 'This request was already answered.']);
        }

        return DB::transaction(function () use ($professor, $leave, $approve, $toTeam, $team) {
            $leave->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $professor->id, 'decided_at' => $this->board->now()]);
            if (! $approve) {
                $this->audit($professor, 'team.leave_rejected', $team, ['student_id' => $leave->user_id], 'rejected '.$leave->user->name.'’s request to leave '.$team->name);
                $leave->user->notify(new AcademicUpdate($professor->name.' rejected your request to leave '.$team->name.'. You stay on the team.', route('student.team.show', $team->project_id), 'team_requests'));

                return 'Leave request rejected. '.$leave->user->name.' stays on '.$team->name.'.';
            }

            return $this->remove($professor, $team, $leave->user, $toTeam ? $team->project->teams()->find($toTeam) : null, 'left');
        });
    }

    /**
     * Take a student off a team: hand their open tasks to the remaining member with the fewest open tasks, and pick a
     * new leader if they led it. Done tasks keep them as assignee so the credit stays theirs.
     *
     * @return int how many tasks were reassigned
     */
    private function detach(Team $team, User $student): int
    {
        $team->members()->detach($student->id);
        $remaining = $team->members()->get();
        $load = $remaining->mapWithKeys(fn (User $member) => [$member->id => $team->tasks()->where('assignee_id', $member->id)->where('status', '!=', 'done')->count()])->all();
        $open = $team->tasks()->where('assignee_id', $student->id)->where('status', '!=', 'done')->orderBy('due_at')->get();
        foreach ($open as $task) {
            asort($load);
            $lightest = $load === [] ? null : array_key_first($load);
            $task->update(['assignee_id' => $lightest]);
            if ($lightest) {
                $load[$lightest]++;
            }
        }
        if ($team->leader_id === $student->id) {
            $team->forceFill(['leader_id' => $remaining->first()?->id])->save();
        }
        TeamRequest::where('project_id', $team->project_id)->where('status', 'pending')->where(fn ($q) => $q->where('sender_id', $student->id)->orWhere('recipient_id', $student->id))->update(['status' => 'cancelled']);

        return $open->count();
    }

    /** FR-44: a warning, never a block. */
    private function warning(Team $team): string
    {
        $size = $team->members()->count();

        return $size > 0 && $size < $this->min($team->project) ? ' Warning: '.$team->name.' now has '.$size.' '.str('student')->plural($size).', below the minimum of '.$this->min($team->project).'.' : '';
    }

    private function audit(User $professor, string $action, Team $team, array $details, string $text): void
    {
        $this->activity->record($professor, $action, $team->project, $team, [...$details, 'text' => $text, 'team_id' => $team->id]);
    }

    private function tellTeam(Team $team, string $message, ?User $except = null): void
    {
        $people = $team->members()->get()->when($except, fn (Collection $c) => $c->reject(fn (User $u) => $u->id === $except->id));
        Notification::send($people, new AcademicUpdate($message, route('student.team.show', $team->project_id), 'team_requests'));
    }
}
