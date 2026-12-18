<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\JoinRequest;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamRequest;
use App\Models\User;
use App\Notifications\AcademicUpdate;
use App\Support\Navigation;
use App\Support\ZinaDemoData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The Student Team page (FR-35–48): academic team formation with requests between classmates and leave requests,
 * and independent projects with invitations, join requests and member removal. Every rule is checked here, on the
 * server; the page shows the same reasons next to each control.
 */
final class TeamService
{
    /** FR-35: a student may have at most this many pending requests. */
    public const MAX_PENDING_REQUESTS = 5;

    /** FR-14: independent projects have at most 10 members. */
    public const INDEPENDENT_MEMBER_LIMIT = 10;

    /** Used when a professor left the team size empty. */
    public const DEFAULT_TEAM_MAX = 4;

    public const DEFAULT_TEAM_MIN = 2;

    private const REQUEST_STATUSES = ['pending' => 'Pending', 'accepted' => 'Accepted', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn', 'cancelled' => 'Cancelled'];

    public function __construct(private ZinaDemoData $demo, private StudentProjects $projects, private Activity $activity)
    {
    }

    public function now(): CarbonImmutable
    {
        return $this->demo->now();
    }

    /** Before the team-choosing deadline (FR-35–36). Without a deadline, formation stays open. */
    public function isForming(Project $project): bool
    {
        return ! $project->formation_deadline || $this->now()->lessThan($this->deadline($project));
    }

    /** The formation deadline is a date; it closes at the end of that day. */
    public function deadline(Project $project): ?CarbonImmutable
    {
        return $project->formation_deadline ? CarbonImmutable::parse($project->formation_deadline->format('Y-m-d').' 17:00') : null;
    }

    /**
     * Housekeeping that a scheduler would do: at the deadline pending requests are cancelled (FR-37),
     * and independent-project invitations expire after seven days (FR-47).
     */
    public function tidy(Project $project): void
    {
        if ($project->isIndependent()) {
            $project->invitations()->where('status', 'pending')->where('expires_at', '<', $this->now())
                ->update(['status' => 'expired', 'responded_at' => $this->now()]);
        } elseif (! $this->isForming($project)) {
            $project->teamRequests()->where('status', 'pending')->update(['status' => 'cancelled', 'responded_at' => $this->deadline($project)]);
            $this->lock($project);
        }
    }

    /**
     * Once, when formation closes (TEAM-3, TEAM-4, TEAM-10). In Auto mode students without a team go at random into
     * teams with space; if none has space and enough of them are left, they form new teams; anyone still left, and in
     * Manual mode everyone without a team, is for the professor to place. The professor hears what happened.
     *
     * @return array{placed: int, unplaced: int}|null null when the project was already locked
     */
    public function lock(Project $project): ?array
    {
        return DB::transaction(function () use ($project) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            // Keyed by the deadline, so if the professor moves it later, formation locks again at the new one.
            if ($project->isIndependent() || $this->isForming($project) || ($project->settings['teams_locked_for'] ?? null) === $project->formation_deadline->format('Y-m-d')) {
                return null;
            }

            $min = $project->team_min ?: self::DEFAULT_TEAM_MIN;
            $onTeams = $project->teams()->with('members')->get()->flatMap->members->pluck('id');
            $waiting = $project->students()->whereNotIn('users.id', $onTeams)->get()->shuffle()->values();
            $placed = collect();

            if ($project->leftover_mode !== 'manual') {
                $placed = $this->placements($project, $waiting);
                $placed->each(fn (array $pair) => $this->addMember($pair[1], $pair[0]));
            }

            $unplaced = $waiting->reject(fn (User $student) => $placed->contains(fn ($pair) => $pair[0]->is($student)))->values();
            $small = $project->teams()->withCount('members')->get()->filter(fn (Team $team) => $team->members_count < $min);
            $project->forceFill(['settings' => [...($project->settings ?? []), 'teams_locked_for' => $project->formation_deadline->format('Y-m-d')]])->save();

            $this->activity->record(null, 'team.formation_locked', $project, null, [
                'text' => 'Teams locked: '.$placed->count().' placed automatically, '.$unplaced->count().' left for the professor',
                'placed' => $placed->map(fn ($pair) => ['student' => $pair[0]->id, 'team' => $pair[1]->id])->all(),
                'unplaced' => $unplaced->modelKeys(),
            ]);

            DB::afterCommit(function () use ($project, $placed, $unplaced, $small) {
                foreach ($placed as [$student, $team]) {
                    $this->notify($student, 'Team formation for '.$project->title.' closed, so you were placed in '.$team->name.'.', $project);
                }
                $lines = array_filter([
                    $placed->isNotEmpty() ? $placed->count().' placed automatically' : null,
                    $unplaced->isNotEmpty() ? $unplaced->count().' still need a team: '.$unplaced->pluck('name')->join(', ') : null,
                    $small->isNotEmpty() ? $small->pluck('name')->join(', ').' '.($small->count() === 1 ? 'is' : 'are').' below the minimum of '.($project->team_min ?: self::DEFAULT_TEAM_MIN) : null,
                ]);
                if ($lines && $project->professor) {
                    $project->professor->notify(new AcademicUpdate('Teams are locked for '.$project->title.'. '.implode('. ', $lines).'.',
                        \Illuminate\Support\Facades\Route::has('professor.teams.index') ? route('professor.teams.index') : url('/academic-updates'), 'team_requests'));
                }
            });

            return ['placed' => $placed->count(), 'unplaced' => $unplaced->count()];
        });
    }

    /**
     * Who goes on which team at random (FR-38): first the teams that already have people and still have space, those
     * below the minimum before the others. Then new teams for the rest: as few as fit, evenly sized, none below the
     * minimum. Teams nobody is on yet are used before making more. Students left out still need the professor.
     *
     * @param  Collection<int, User>  $waiting
     * @return Collection<int, array{0: User, 1: Team}>
     */
    public function placements(Project $project, Collection $waiting): Collection
    {
        $max = $this->teamMax($project);
        $min = $project->team_min ?: self::DEFAULT_TEAM_MIN;
        $teams = $project->teams()->withCount('members')->orderBy('id')->get();
        $empty = $teams->where('members_count', 0)->values();
        $open = $teams->where('members_count', '>', 0);
        $rest = $waiting->shuffle()->values();
        $pairs = collect();

        while ($rest->isNotEmpty()) {
            $space = $open->filter(fn (Team $team) => $team->members_count < $max);
            $small = $space->filter(fn (Team $team) => $team->members_count < $min);
            if ($space->isEmpty()) {
                break;
            }
            $team = ($small->isNotEmpty() ? $small : $space)->random();
            $team->members_count++;
            $pairs->push([$rest->shift(), $team]);
        }

        $count = (int) ceil($rest->count() / $max);
        while ($count > 0 && intdiv($rest->count(), $count) < $min) {
            $count--;
        }
        $placeable = min($rest->count(), $count * $max);
        for ($i = 0; $i < $count; $i++) {
            $size = intdiv($placeable, $count) + ($i < $placeable % $count ? 1 : 0);
            $team = $empty->shift() ?? $project->teams()->create(['name' => $this->nextTeamName($project)]);
            foreach ($rest->splice(0, $size) as $student) {
                $pairs->push([$student, $team]);
            }
        }

        return $pairs;
    }

    /** The default name, Team N (FR-41), skipping names already taken. */
    public function nextTeamName(Project $project): string
    {
        $names = $project->teams()->pluck('name');
        for ($number = $names->count() + 1; $names->contains('Team '.$number); $number++);

        return 'Team '.$number;
    }

    private function teamMax(Project $project): int
    {
        return $project->isIndependent() ? self::INDEPENDENT_MEMBER_LIMIT : ($project->team_max ?: self::DEFAULT_TEAM_MAX);
    }

    private function professorName(Project $project): string
    {
        return $project->professor?->name ?? 'your professor';
    }

    /**
     * Everything the team page shows.
     *
     * @return array<string, mixed>
     */
    public function page(Project $project, User $viewer): array
    {
        $this->tidy($project);
        $team = $this->projects->teamOf($project, $viewer);
        $team?->load(['members', 'leader', 'leaderAssignedBy']);
        $leader = $team?->leader;
        // The leader first, then in the order people joined.
        $members = ($team ? $team->members : collect())->sortBy(fn (User $member) => [$leader?->is($member) ? 0 : 1, (string) $member->pivot->created_at, $member->id]);

        $people = $members->map(fn (User $member) => [
            ...$this->projects->person($member, $viewer),
            'is_leader' => $leader !== null && $leader->is($member),
        ])->values()->all();

        if (! $team && ! $project->isIndependent()) {
            // An unassigned student still sees requests; the page treats them as a team of one.
            $people = [[...$this->projects->person($viewer, $viewer), 'is_leader' => false]];
        }

        $leave = $team ? LeaveRequest::where('team_id', $team->id)->where('user_id', $viewer->id)->where('status', 'pending')->latest('id')->first() : null;
        $summary = $this->projects->summary($project, $team);

        $base = [
            'project' => [...$summary, 'team' => $team?->name ?? ($project->isIndependent() ? null : 'No team yet')],
            'viewer' => $this->projects->person($viewer, $viewer),
            'has_team' => $team !== null,
            'members' => $people,
            'member_count' => count($people),
            'is_member' => $team !== null || ! $project->isIndependent(),
            'is_leader' => $leader !== null && $leader->is($viewer),
            'leader' => $leader ? $this->projects->person($leader) : null,
            'leader_assigned_by' => $team?->leaderAssignedBy?->name ?? $this->professorName($project),
            'professor' => $this->professorName($project),
            'leave' => $leave ? ['reason' => $leave->reason, 'when' => $leave->created_at->display('M j, g:i A'), 'by' => $viewer->name] : null,
        ];

        if ($project->isIndependent()) {
            $team ??= $this->projects->independentTeam($project);
            $pendingInvites = $project->invitations()->where('status', 'pending')->count();
            $count = $team->members()->count();

            return [
                ...$base,
                'kind' => 'independent',
                'capacity' => self::INDEPENDENT_MEMBER_LIMIT,
                'is_full' => $count >= self::INDEPENDENT_MEMBER_LIMIT,
                'seats_left' => self::INDEPENDENT_MEMBER_LIMIT - $count - $pendingInvites,
                'join_code' => $project->fresh()->join_code,
                'join_link' => route('projects.join', $project->fresh()->join_code),
                'invitations' => $project->invitations()->oldest('id')->get()->map(fn (ProjectInvitation $invite) => [
                    'id' => (string) $invite->id,
                    'to' => $invite->identifier,
                    'status' => ProjectInvitation::STATUSES[$invite->status],
                    'note' => $this->invitationNote($invite),
                ])->all(),
                'join_requests' => $project->joinRequests()->where('status', 'pending')->whereHas('user')->with('user')->oldest('id')->get()->map(fn (JoinRequest $request) => [
                    'id' => (string) $request->id,
                    'person' => $this->projects->person($request->user),
                    'status' => 'Pending',
                    'note' => 'Requested with the join code · '.$request->created_at->display('M j'),
                    'message' => $request->message,
                ])->all(),
            ];
        }

        $forming = $this->isForming($project);
        $deadline = $this->deadline($project);
        $hoursLeft = $deadline ? (int) $this->now()->diffInHours($deadline, false) : null;
        $capacity = $this->teamMax($project);
        $requests = $project->teamRequests()->whereHas('sender')->whereHas('recipient')->with(['sender', 'recipient'])->where(fn ($query) => $query->where('sender_id', $viewer->id)->orWhere('recipient_id', $viewer->id))->oldest('id')->get();

        return [
            ...$base,
            'kind' => 'academic',
            'phase' => $forming ? 'forming' : 'locked',
            'clock' => $this->now()->display('l, F j'),
            'capacity' => $capacity,
            'minimum' => $project->team_min ?: self::DEFAULT_TEAM_MIN,
            'is_full' => count($people) >= $capacity,
            'deadline' => $deadline ?? $this->now(),
            'deadline_label' => $deadline?->display('D, M j · g:i A') ?? 'No deadline set',
            'deadline_countdown' => match (true) {
                $hoursLeft === null => ['label' => 'Open', 'tone' => 'info'],
                $hoursLeft > 0 => ['label' => intdiv($hoursLeft, 24) >= 1 ? intdiv($hoursLeft, 24).' '.(intdiv($hoursLeft, 24) === 1 ? 'day' : 'days').' left' : $hoursLeft.' '.Str::plural('hour', $hoursLeft).' left', 'tone' => $hoursLeft <= 72 ? 'warning' : 'info'],
                $forming => ['label' => 'Less than an hour left', 'tone' => 'warning'],
                default => ['label' => 'Closed', 'tone' => 'neutral'],
            },
            'incoming' => $requests->where('recipient_id', $viewer->id)->map(fn (TeamRequest $request) => $this->presentRequest($request, $request->sender))->values()->all(),
            'outgoing' => $requests->where('sender_id', $viewer->id)->map(fn (TeamRequest $request) => $this->presentRequest($request, $request->recipient))->values()->all(),
            'pending_outgoing' => $requests->where('sender_id', $viewer->id)->where('status', 'pending')->count(),
            'max_pending' => self::MAX_PENDING_REQUESTS,
            'classmates' => $this->classmates($project, $viewer, $team)->mapWithKeys(fn (User $user) => [(string) $user->id => $user->name])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRequest(TeamRequest $request, User $other): array
    {
        return [
            'id' => (string) $request->id,
            'person' => $this->projects->person($other),
            'status' => self::REQUEST_STATUSES[$request->status],
            'sent' => $request->created_at->display('M j'),
        ];
    }

    private function invitationNote(ProjectInvitation $invite): string
    {
        return match ($invite->status) {
            'pending' => 'Sent '.$invite->created_at->display('M j').' · expires '.$invite->expires_at->display('M j'),
            'accepted' => 'Joined '.($invite->responded_at ?? $invite->updated_at)->display('M j'),
            'declined' => 'Declined '.($invite->responded_at ?? $invite->updated_at)->display('M j'),
            'expired' => 'Expired '.$invite->expires_at->display('M j').' · not answered within 7 days',
            default => 'Cancelled by the leader · '.($invite->responded_at ?? $invite->updated_at)->display('M j'),
        };
    }

    /**
     * Classmates the viewer can send a request to: taking part in the project, not on the viewer's team, and with no
     * request already pending between the two (FR-35).
     *
     * @return Collection<int, User>
     */
    public function classmates(Project $project, User $viewer, ?Team $team): Collection
    {
        if ($project->isIndependent()) {
            return collect();
        }

        $teammates = $team ? $team->members()->pluck('users.id') : collect([$viewer->id]);
        $pending = $project->teamRequests()->where('status', 'pending')
            ->where(fn ($query) => $query->where('sender_id', $viewer->id)->orWhere('recipient_id', $viewer->id))
            ->get()->flatMap(fn (TeamRequest $request) => [$request->sender_id, $request->recipient_id]);

        return $project->students()
            ->whereNotIn('users.id', $teammates->merge($pending)->push($viewer->id)->unique())
            ->orderBy('name')->get();
    }

    /**
     * Why the viewer may not do $action, or null when they may (FR-35–47).
     */
    public function refusal(Project $project, User $viewer, string $action): ?string
    {
        $team = $this->projects->teamOf($project, $viewer);

        if ($project->isIndependent()) {
            if (! $team) {
                return 'You’re not a member of this project.';
            }
            $leader = $team->leader;

            return match ($action) {
                'invite', 'cancel-invitation', 'approve-join', 'decline-join', 'remove-member', 'transfer-leadership' => $leader?->is($viewer) ? null : 'Only the project leader, '.($leader?->name ?? 'the creator').', can manage members and invitations.',
                'leave-project' => $leader?->is($viewer) ? 'Transfer leadership to another member before you leave.' : null,
                default => 'That action is only for academic teams.',
            };
        }

        $pendingLeave = $team && LeaveRequest::where('team_id', $team->id)->where('user_id', $viewer->id)->where('status', 'pending')->exists();
        $deadline = $this->deadline($project);

        return match ($action) {
            'accept', 'decline', 'withdraw', 'send' => $this->isForming($project) ? null : 'Team formation closed on '.$deadline->display('M j').'. Teams are locked, so requests can’t change. Ask '.$this->professorName($project).' if something needs fixing.',
            'leave' => match (true) {
                ! $team => 'You’re not on a team, so there’s nothing to leave.',
                $pendingLeave => 'You already asked to leave. '.$this->professorName($project).' will reply soon.',
                default => null,
            },
            'withdraw-leave' => $pendingLeave ? null : 'There’s no leave request to withdraw.',
            default => 'That action is only for independent projects.',
        };
    }

    /**
     * Rules that depend on the current state. Returns [field, message] when the action can't go ahead.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: string, 1: string}|null
     */
    public function problem(Project $project, User $viewer, string $action, ?string $item, array $input): ?array
    {
        $team = $this->projects->teamOf($project, $viewer);
        $name = $team?->name ?? 'Your team';
        $capacity = $this->teamMax($project);
        $count = $team ? $team->members()->count() : 1;

        switch ($action) {
            case 'send':
                if ($count >= $capacity) {
                    return ['student', "{$name} is full ({$count} of {$capacity}), so you can’t send more requests."];
                }
                if ($project->teamRequests()->where('sender_id', $viewer->id)->where('status', 'pending')->count() >= self::MAX_PENDING_REQUESTS) {
                    return ['student', 'You already have '.self::MAX_PENDING_REQUESTS.' pending requests, the most allowed. Withdraw one before you send another.'];
                }

                return null;

            case 'accept':
            case 'decline':
                $request = $project->teamRequests()->whereKey((int) $item)->where('recipient_id', $viewer->id)->where('status', 'pending')->whereHas('sender')->first();
                if (! $request) {
                    return ['request', 'That request isn’t pending any more.'];
                }
                if ($action === 'decline') {
                    return null;
                }
                $senderTeam = $this->projects->teamOf($project, $request->sender);
                if ($team && $senderTeam && ! $team->is($senderTeam)) {
                    return ['request', $request->sender->name.' is already on '.$senderTeam->name.'. Decline this request instead.'];
                }
                $joining = $team ?? $senderTeam;
                $size = $joining ? $joining->members()->count() : 1;
                if ($size >= $capacity) {
                    return ['request', ($joining?->name ?? $name)." is already full ({$size} of {$capacity}). Decline this request instead."];
                }
                if ($size + 1 >= $capacity && ! filter_var($input['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    return ['request', 'Accepting fills '.($joining?->name ?? 'the team').'. Confirm to continue.'];
                }

                return null;

            case 'withdraw':
                return $project->teamRequests()->whereKey((int) $item)->where('sender_id', $viewer->id)->where('status', 'pending')->exists()
                    ? null : ['request', 'That request isn’t pending any more.'];

            case 'invite':
                $identifier = Str::lower(trim((string) ($input['identifier'] ?? '')));
                $members = $team?->members()->get() ?? collect();
                $taken = $members->flatMap(fn (User $user) => [Str::lower($user->email), $user->username()]);
                if ($taken->contains($identifier)) {
                    return ['identifier', 'That person is already a member.'];
                }
                $invitee = $this->invitee($identifier);
                if ($invitee && Navigation::normalise((string) $invitee->role) !== 'student') {
                    return ['identifier', 'Only students can join an independent project.'];
                }
                if ($invitee && $project->joinRequests()->where('user_id', $invitee->id)->where('status', 'pending')->exists()) {
                    return ['identifier', 'They already asked to join. Approve their request on this page instead.'];
                }
                // The same person can be invited by email or by username.
                if ($project->invitations()->where('status', 'pending')->where(fn ($query) => $query->whereRaw('lower(identifier) = ?', [$identifier])
                    ->when($invitee, fn ($same) => $same->orWhere('invitee_id', $invitee->id)))->exists()) {
                    return ['identifier', 'You already invited them. Their invitation is still pending.'];
                }
                if ($members->count() + $project->invitations()->where('status', 'pending')->count() >= self::INDEPENDENT_MEMBER_LIMIT) {
                    return ['identifier', 'The project is at its limit of '.self::INDEPENDENT_MEMBER_LIMIT.' members, counting pending invitations.'];
                }

                return null;

            case 'cancel-invitation':
                return $project->invitations()->whereKey((int) $item)->where('status', 'pending')->exists()
                    ? null : ['invitation', 'Only pending invitations can be cancelled.'];

            case 'approve-join':
            case 'decline-join':
                if (! $project->joinRequests()->whereKey((int) $item)->where('status', 'pending')->whereHas('user')->exists()) {
                    return ['join', 'That request isn’t pending any more.'];
                }
                if ($action === 'approve-join' && $count >= self::INDEPENDENT_MEMBER_LIMIT) {
                    return ['join', 'The project already has '.self::INDEPENDENT_MEMBER_LIMIT.' members, the most allowed.'];
                }

                return null;

            case 'transfer-leadership':
                $member = $team?->members()->where('users.id', (int) ($input['member'] ?? 0))->first();

                return $member && $member->id !== $team->leader_id ? null : ['member', 'Choose another member of the project.'];

            case 'remove-member':
                $member = $team?->members()->where('users.id', (int) $item)->first();
                if (! $member) {
                    return ['member', 'That person isn’t a member.'];
                }

                return $team->leader_id === $member->id ? ['member', 'Transfer leadership before the leader leaves the project.'] : null;
        }

        return null;
    }

    /**
     * Apply an action that passed refusal() and problem(). Returns the message the page shows.
     *
     * @param  array<string, mixed>  $input
     */
    public function apply(Project $project, User $viewer, string $action, ?string $item, array $input): string
    {
        return DB::transaction(function () use ($project, $viewer, $action, $item, $input) {
            $now = $this->now();
            $team = $this->projects->teamOf($project, $viewer);

            switch ($action) {
                case 'send':
                    $recipient = User::findOrFail((int) $input['student']);
                    $request = $project->teamRequests()->create(['sender_id' => $viewer->id, 'recipient_id' => $recipient->id]);
                    $this->activity->record($viewer, 'team.request_sent', $project, $request, ['text' => 'sent a team request to '.$recipient->name]);
                    $this->notify($recipient, $viewer->name.' wants to team up on '.$project->title.'.', $project);

                    return 'Request sent to '.$recipient->name.'.';

                case 'accept':
                    $request = $project->teamRequests()->with('sender')->findOrFail((int) $item);
                    $joined = $this->placeTogether($project, $viewer, $request->sender, $team);
                    $request->update(['status' => 'accepted', 'responded_at' => $now]);
                    $this->activity->record($viewer, 'team.request_accepted', $project, $joined, ['text' => 'accepted '.$request->sender->name.' into '.$joined->name, 'team' => $joined->name]);
                    $this->notify($request->sender, $viewer->name.' accepted your request. You’re both on '.$joined->name.' for '.$project->title.'.', $project);

                    return $request->sender->name.' joined '.$joined->name.'.';

                case 'decline':
                    $request = $project->teamRequests()->with('sender')->findOrFail((int) $item);
                    $request->update(['status' => 'declined', 'responded_at' => $now]);
                    $this->notify($request->sender, $viewer->name.' declined your team request on '.$project->title.'.', $project);

                    return $request->sender->name.'’s request was declined.';

                case 'withdraw':
                    $request = $project->teamRequests()->with('recipient')->findOrFail((int) $item);
                    $request->update(['status' => 'withdrawn', 'responded_at' => $now]);

                    return 'Your request to '.$request->recipient->name.' was withdrawn.';

                case 'leave':
                    $leave = LeaveRequest::create(['team_id' => $team->id, 'user_id' => $viewer->id, 'reason' => $input['reason']]);
                    $this->activity->record($viewer, 'team.leave_requested', $project, $leave, ['text' => 'asked to leave '.$team->name, 'team' => $team->name, 'reason' => $input['reason']]);
                    $this->notify($project->professor, $viewer->name.' asked to leave '.$team->name.' on '.$project->title.'.', $project, Navigation::href('professor.teams.index'));

                    return 'Leave request sent to '.$this->professorName($project).'. You stay on '.$team->name.' until they approve it.';

                case 'withdraw-leave':
                    LeaveRequest::where('team_id', $team->id)->where('user_id', $viewer->id)->where('status', 'pending')->update(['status' => 'withdrawn']);

                    return 'Leave request withdrawn. Nothing changed on your team.';

                case 'invite':
                    $identifier = trim((string) $input['identifier']);
                    $invitee = $this->invitee(Str::lower($identifier));
                    $invitation = $project->invitations()->create([
                        'invited_by' => $viewer->id,
                        'invitee_id' => $invitee?->id,
                        'identifier' => $identifier,
                        'expires_at' => $now->addDays(ProjectInvitation::LIFETIME_DAYS),
                    ]);
                    $invitation->forceFill(['created_at' => $now])->save();
                    $this->activity->record($viewer, 'project.invited', $project, $invitation, ['text' => 'invited '.$identifier]);
                    $this->notify($invitee, $viewer->name.' invited you to join '.$project->title.'. The invitation expires in '.ProjectInvitation::LIFETIME_DAYS.' days.', $project, route('projects.join', $project->fresh()->join_code));

                    return 'Invitation sent to '.$identifier.'. It expires in '.ProjectInvitation::LIFETIME_DAYS.' days.';

                case 'cancel-invitation':
                    $invitation = $project->invitations()->findOrFail((int) $item);
                    $invitation->update(['status' => 'cancelled', 'responded_at' => $now]);

                    return 'Invitation to '.$invitation->identifier.' cancelled. The link no longer works.';

                case 'approve-join':
                case 'decline-join':
                    $request = $project->joinRequests()->with('user')->findOrFail((int) $item);
                    $approved = $action === 'approve-join';
                    $request->update(['status' => $approved ? 'approved' : 'rejected', 'decided_at' => $now]);
                    if ($approved) {
                        $this->addMember($team, $request->user);
                        $this->activity->record($viewer, 'project.join_approved', $project, $request, ['text' => 'approved '.$request->user->name.'’s join request']);
                    }
                    $this->notify($request->user, $approved ? $viewer->name.' approved your request. You joined '.$project->title.'.' : $viewer->name.' declined your request to join '.$project->title.'.', $project, $approved ? null : route('student.dashboard'));

                    return $request->user->name.($approved ? ' joined the project.' : '’s request was declined.');

                case 'transfer-leadership':
                    $member = $team->members()->where('users.id', (int) $input['member'])->firstOrFail();
                    $team->update(['leader_id' => $member->id]);
                    $project->update(['owner_id' => $member->id]); // the project follows its leader, also if the creator leaves
                    AuditLog::record($viewer, 'project.leadership_transferred', $project, ['from' => $viewer->id, 'to' => $member->id]);
                    $this->activity->record($viewer, 'project.leader_changed', $project, $member, ['text' => 'made '.$member->name.' the project leader']);
                    $this->notify($member, $viewer->name.' made you the leader of '.$project->title.'.', $project);

                    return $member->name.' leads the project now.';

                case 'leave-project':
                    $team->members()->detach($viewer->id);
                    Task::where('team_id', $team->id)->where('assignee_id', $viewer->id)->where('status', '!=', 'done')->update(['assignee_id' => null]);
                    $this->activity->record($viewer, 'project.member_left', $project, $viewer, ['text' => 'left the project']);
                    $this->notify($team->leader, $viewer->name.' left '.$project->title.'. Their open tasks have no assignee now.', $project);

                    return 'You left '.$project->title.'. Your finished work stays credited to you.';

                case 'remove-member':
                    $member = $team->members()->where('users.id', (int) $item)->firstOrFail();
                    $team->members()->detach($member->id);
                    // FR-43: open tasks go back to the leader to reassign; finished work stays credited.
                    Task::where('team_id', $team->id)->where('assignee_id', $member->id)->where('status', '!=', 'done')->update(['assignee_id' => null]);
                    $this->activity->record($viewer, 'project.member_removed', $project, $member, ['text' => 'removed '.$member->name.' from the project']);
                    $this->notify($member, $viewer->name.' removed you from '.$project->title.'. Your finished work stays credited.', $project, route('student.dashboard'));

                    return $member->name.' was removed. Their finished work stays credited.';
            }

            return '';
        });
    }

    /**
     * Put the two students of an accepted request on the same team: the recipient's, the sender's, or a new
     * "Team N" when neither has one yet (FR-41).
     */
    private function placeTogether(Project $project, User $recipient, User $sender, ?Team $recipientTeam): Team
    {
        $senderTeam = $this->projects->teamOf($project, $sender);
        $team = $recipientTeam ?? $senderTeam;

        if (! $team) {
            $team = $project->teams()->create(['name' => $this->nextTeamName($project)]);
        }

        foreach ([$recipient, $sender] as $student) {
            $this->addMember($team, $student);
        }

        return $team;
    }

    /**
     * Tell someone about a team change on the channels they chose for team requests (FR-75). Sent once the change
     * is committed.
     */
    private function notify(?User $person, string $message, Project $project, ?string $url = null): void
    {
        $person?->notify(new AcademicUpdate($message, $url ?? route('student.team.show', $project->id), 'team_requests'));
    }

    /** The account a lower-case email or username belongs to, if there is one (FR-46). */
    private function invitee(string $identifier): ?User
    {
        return str_contains($identifier, '@')
            ? User::whereRaw('lower(email) = ?', [$identifier])->first()
            : User::whereRaw('lower(email) like ?', [str_replace(['%', '_'], ['\%', '\_'], $identifier).'@%'])->first();
    }

    private function addMember(Team $team, User $user): void
    {
        $team->members()->syncWithoutDetaching([$user->id]);
    }

    /**
     * The limited preview someone sees with a join code (FR-46): the project name and its leader, nothing else.
     *
     * @return array<string, mixed>|null
     */
    public function preview(string $code, User $viewer): ?array
    {
        $project = Project::where('type', 'independent')->where('join_code', Str::upper(trim($code)))->first();
        if (! $project) {
            return null;
        }

        $this->tidy($project);
        $team = $this->projects->independentTeam($project);
        $leader = $team->leader;
        $invitation = $project->invitations()->where('status', 'pending')->where(fn ($query) => $query
            ->where('invitee_id', $viewer->id)
            ->orWhereRaw('lower(identifier) in (?, ?)', [Str::lower($viewer->email), $viewer->username()]))->latest('id')->first();

        return [
            'project' => $project,
            'title' => $project->title,
            'code' => $project->join_code,
            'leader' => $leader?->name,
            'member_count' => $team->members()->count(),
            'capacity' => self::INDEPENDENT_MEMBER_LIMIT,
            'is_member' => $team->members()->where('users.id', $viewer->id)->exists(),
            'is_finished' => $project->isFinished(),
            'pending_request' => $project->joinRequests()->where('user_id', $viewer->id)->where('status', 'pending')->exists(),
            'invitation' => $invitation,
            'team' => $team,
        ];
    }

    /**
     * Someone with the code asks to join. The leader approves or declines on the team page.
     */
    public function requestToJoin(Project $project, User $viewer, ?string $message): JoinRequest
    {
        $request = $project->joinRequests()->create(['user_id' => $viewer->id, 'message' => $message]);
        $request->forceFill(['created_at' => $this->now()])->save();
        $this->activity->record($viewer, 'project.join_requested', $project, $request, ['text' => 'asked to join']);
        $this->notify($this->projects->independentTeam($project)->leader, $viewer->name.' asked to join '.$project->title.'.', $project);

        return $request;
    }

    /**
     * The invitee answers an invitation (FR-47). Expired or cancelled invitations can't be accepted.
     */
    public function answerInvitation(ProjectInvitation $invitation, User $viewer, bool $accept): string
    {
        return DB::transaction(function () use ($invitation, $viewer, $accept) {
            $project = $invitation->project;
            $team = $this->projects->independentTeam($project);
            $invitation->update(['status' => $accept ? 'accepted' : 'declined', 'invitee_id' => $viewer->id, 'responded_at' => $this->now()]);

            $this->notify($team->leader, $viewer->name.($accept ? ' joined ' : ' declined your invitation to ').$project->title.'.', $project);

            if (! $accept) {
                return 'You declined the invitation to '.$project->title.'.';
            }

            $this->addMember($team, $viewer);
            $this->activity->record($viewer, 'project.invitation_accepted', $project, $invitation, ['text' => 'joined the project']);

            return 'You joined '.$project->title.'.';
        });
    }
}
