<?php

namespace Tests\Feature;

use App\Models\JoinRequest;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\Task;
use App\Models\TeamRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentTeamTest extends TestCase
{
    use RefreshDatabase;

    private const ACADEMIC = '/student/projects/software-engineering-capstone/team';

    private const INDEPENDENT = '/student/projects/campus-navigation-app/team';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $key): User
    {
        return match ($key) {
            'aya' => User::where('email', 'student@demo.milestone.test')->firstOrFail(),
            'omar' => User::where('email', 'independent@demo.milestone.test')->firstOrFail(),
            default => User::where('email', 'like', $key.'.%@university.edu')->firstOrFail(),
        };
    }

    private function as(string $key): static
    {
        return $this->actingAs($this->user($key));
    }

    private function capstone(): Project
    {
        return Project::where('title', 'Software Engineering Capstone')->firstOrFail();
    }

    private function campus(): Project
    {
        return Project::where('title', 'Campus Navigation App')->firstOrFail();
    }

    /** Team formation still open: the deadline moves after the demo clock (Oct 13). */
    private function forming(): void
    {
        $this->capstone()->update(['formation_deadline' => '2026-10-15']);
    }

    private function pendingRequest(string $from, string $to): TeamRequest
    {
        return $this->capstone()->teamRequests()->create(['sender_id' => $this->user($from)->id, 'recipient_id' => $this->user($to)->id]);
    }

    public function test_the_locked_team_shows_capacity_leader_and_the_lock_banner(): void
    {
        $this->as('aya')->get(self::ACADEMIC)
            ->assertOk()
            ->assertSee('Team 1')
            ->assertSee('3 of 4 members')
            ->assertSee('Teams are locked.')
            ->assertSee('cancelled automatically')
            ->assertSee('Assigned by Professor Lee')
            ->assertSee('Malek Mansour')
            ->assertSee('Cancelled')
            ->assertSee('Academic');
    }

    public function test_pending_requests_are_cancelled_once_the_deadline_passes(): void
    {
        $this->forming();
        $request = $this->pendingRequest('dina', 'aya');
        $this->capstone()->update(['formation_deadline' => '2026-10-01']);

        $this->as('aya')->get(self::ACADEMIC)->assertOk();
        $this->assertSame('cancelled', $request->fresh()->status);
    }

    public function test_requests_are_refused_once_teams_are_locked(): void
    {
        $id = TeamRequest::where('sender_id', $this->user('dina')->id)->value('id');

        $this->as('aya')->post(self::ACADEMIC."/requests/{$id}/accept", ['confirmed' => 1])->assertForbidden();
        $this->post(self::ACADEMIC.'/outgoing', ['student' => $this->user('tarek')->id])->assertForbidden();
    }

    public function test_before_the_deadline_requests_can_be_answered(): void
    {
        $this->forming();
        $this->pendingRequest('dina', 'aya');
        $this->pendingRequest('aya', 'laila');

        $this->as('aya')->get(self::ACADEMIC)
            ->assertOk()
            ->assertSee('Team formation is open until')
            ->assertSee('2 days left')
            ->assertSee('Withdraw')
            ->assertSee('Send request')
            ->assertSee('Karim Saleh');
    }

    public function test_accepting_a_request_that_fills_the_team_needs_confirmation(): void
    {
        $this->forming();
        $request = $this->pendingRequest('dina', 'aya');

        $this->as('aya')->from(self::ACADEMIC)
            ->post(self::ACADEMIC."/requests/{$request->id}/accept")
            ->assertSessionHasErrors(['request' => 'Accepting fills Team 1. Confirm to continue.']);

        $this->post(self::ACADEMIC."/requests/{$request->id}/accept", ['confirmed' => 1])
            ->assertRedirect(self::ACADEMIC)
            ->assertSessionHas('team_status', 'Dina Nasser joined Team 1.');

        $this->assertSame('accepted', $request->fresh()->status);
        $this->assertTrue(\App\Models\Team::where('name', 'Team 1')->whereHas('members', fn ($member) => $member->where('users.id', $this->user('dina')->id))->exists());
    }

    public function test_a_full_team_refuses_more_members(): void
    {
        $this->forming();
        $dina = $this->pendingRequest('dina', 'aya');
        $karim = $this->pendingRequest('karim', 'aya');
        $this->as('aya')->post(self::ACADEMIC."/requests/{$dina->id}/accept", ['confirmed' => 1]);

        $this->get(self::ACADEMIC)->assertSee('4 of 4 members')->assertSee('Team 1 is full.');

        $this->from(self::ACADEMIC)
            ->post(self::ACADEMIC."/requests/{$karim->id}/accept", ['confirmed' => 1])
            ->assertSessionHasErrors(['request' => 'Team 1 is already full (4 of 4). Decline this request instead.']);
    }

    public function test_two_students_without_a_team_form_a_new_one(): void
    {
        $this->forming();
        $this->as('dina')->post(self::ACADEMIC.'/outgoing', ['student' => $this->user('karim')->id])->assertSessionHasNoErrors();
        $request = TeamRequest::where('sender_id', $this->user('dina')->id)->where('status', 'pending')->firstOrFail();

        $this->as('karim')->post(self::ACADEMIC."/requests/{$request->id}/accept")
            ->assertSessionHas('team_status', 'Dina Nasser joined Team 9.');

        $team = $this->capstone()->teams()->where('name', 'Team 9')->firstOrFail();
        $this->assertEqualsCanonicalizing([$this->user('dina')->id, $this->user('karim')->id], $team->members()->pluck('user_id')->all());
    }

    public function test_a_student_can_have_at_most_five_pending_requests(): void
    {
        $this->forming();
        $this->as('aya');
        foreach (['dina', 'karim', 'laila', 'ziad', 'mariam'] as $key) {
            $this->post(self::ACADEMIC.'/outgoing', ['student' => $this->user($key)->id])->assertSessionHasNoErrors();
        }

        $this->from(self::ACADEMIC)
            ->post(self::ACADEMIC.'/outgoing', ['student' => $this->user('tarek')->id])
            ->assertSessionHasErrors(['student' => 'You already have 5 pending requests, the most allowed. Withdraw one before you send another.']);
    }

    public function test_requests_must_go_to_a_listed_classmate(): void
    {
        $this->forming();

        // A teammate, and a student who isn't in the course.
        $this->as('aya')->from(self::ACADEMIC)->post(self::ACADEMIC.'/outgoing', ['student' => $this->user('malek')->id])->assertSessionHasErrors('student');
        $this->from(self::ACADEMIC)->post(self::ACADEMIC.'/outgoing', ['student' => $this->user('salma')->id])->assertSessionHasErrors('student');
    }

    public function test_a_sent_request_can_be_withdrawn(): void
    {
        $this->forming();
        $request = $this->pendingRequest('aya', 'laila');

        $this->as('aya')
            ->post(self::ACADEMIC."/outgoing/{$request->id}/withdraw")
            ->assertSessionHas('team_status', 'Your request to Laila Fawzy was withdrawn.');
        $this->assertSame('withdrawn', $request->fresh()->status);

        // Someone else's request can't be withdrawn.
        $other = $this->pendingRequest('karim', 'laila');
        $this->from(self::ACADEMIC)->post(self::ACADEMIC."/outgoing/{$other->id}/withdraw")->assertSessionHasErrors('request');
    }

    public function test_a_leave_request_needs_a_reason_keeps_you_on_the_team_and_reaches_the_professor(): void
    {
        $this->as('malek')->from(self::ACADEMIC)->post(self::ACADEMIC.'/leave', ['reason' => 'short'])->assertSessionHasErrors('reason');

        $this->post(self::ACADEMIC.'/leave', ['reason' => 'My schedule no longer overlaps with the team.'])->assertRedirect(self::ACADEMIC);

        $this->get(self::ACADEMIC)
            ->assertSee('Leave request pending')
            ->assertSee('You stay on Team 1')
            ->assertSee('My schedule no longer overlaps with the team.');
        $this->assertTrue(\App\Models\Team::where('name', 'Team 1')->whereHas('members', fn ($member) => $member->where('users.id', $this->user('malek')->id))->exists());

        $this->post(self::ACADEMIC.'/leave', ['reason' => 'Asking a second time, just in case.'])->assertForbidden();

        $this->as('aya')->get('/professor/dashboard'); // a student can't open it
        $this->actingAs(User::where('email', 'professor@demo.milestone.test')->first())
            ->get('/professor/dashboard')
            ->assertSee('Malek Mansour asked to leave Team 1');

        $this->as('malek')->post(self::ACADEMIC.'/leave/withdraw')->assertSessionHas('team_status', 'Leave request withdrawn. Nothing changed on your team.');
        $this->assertSame('withdrawn', LeaveRequest::firstOrFail()->status);
    }

    public function test_the_leave_dialog_works_without_javascript(): void
    {
        $this->as('aya')->get(self::ACADEMIC.'?confirm=leave-dialog')
            ->assertOk()
            ->assertSee('data-as-dialog-static', false)
            ->assertSee('Professor Lee gets your request and decides.');
    }

    public function test_the_independent_team_shows_members_code_invitations_and_requests(): void
    {
        $this->as('aya')->get(self::INDEPENDENT)
            ->assertOk()
            ->assertSee('Campus Navigation App')
            ->assertSee('4 of 10 members')
            ->assertSee('CNA-7Q4K')
            ->assertSee(url('/join/CNA-7Q4K'))
            ->assertSee('Karim Saleh')
            ->assertSee('I built the indoor maps')
            ->assertSeeInOrder(['Pending', 'Accepted', 'Declined', 'Expired', 'Cancelled'])
            ->assertSee('Independent');
    }

    public function test_the_leader_can_invite_and_invitations_are_validated(): void
    {
        $this->as('aya');
        $this->from(self::INDEPENDENT)->post(self::INDEPENDENT.'/invitations', ['identifier' => 'not an email!'])->assertSessionHasErrors('identifier');
        $this->from(self::INDEPENDENT)->post(self::INDEPENDENT.'/invitations', ['identifier' => 'malek.mansour@university.edu'])
            ->assertSessionHasErrors(['identifier' => 'That person is already a member.']);
        $this->from(self::INDEPENDENT)->post(self::INDEPENDENT.'/invitations', ['identifier' => 'malek.mansour'])
            ->assertSessionHasErrors(['identifier' => 'That person is already a member.']);
        $this->from(self::INDEPENDENT)->post(self::INDEPENDENT.'/invitations', ['identifier' => 'hana.youssef@university.edu'])
            ->assertSessionHasErrors(['identifier' => 'You already invited them. Their invitation is still pending.']);

        $this->post(self::INDEPENDENT.'/invitations', ['identifier' => 'rana.samir'])
            ->assertSessionHas('team_status', 'Invitation sent to rana.samir. It expires in 7 days.');

        $invitation = ProjectInvitation::where('identifier', 'rana.samir')->firstOrFail();
        $this->assertSame($this->user('rana')->id, $invitation->invitee_id);
        $this->assertSame('2026-10-20', $invitation->expires_at->format('Y-m-d'));
    }

    public function test_the_project_stops_at_ten_members(): void
    {
        $this->as('aya');
        foreach (['a.one', 'b.two', 'c.three', 'd.four', 'e.five'] as $username) {
            $this->post(self::INDEPENDENT.'/invitations', ['identifier' => $username])->assertSessionHasNoErrors();
        }

        $this->from(self::INDEPENDENT)
            ->post(self::INDEPENDENT.'/invitations', ['identifier' => 'f.six'])
            ->assertSessionHasErrors(['identifier' => 'The project is at its limit of 10 members, counting pending invitations.']);
    }

    public function test_join_requests_can_be_approved_and_invitations_cancelled(): void
    {
        $karim = JoinRequest::firstOrFail();
        $this->as('aya')->post(self::INDEPENDENT."/join-requests/{$karim->id}/approve")->assertSessionHas('team_status', 'Karim Saleh joined the project.');
        $this->get(self::INDEPENDENT)->assertSee('5 of 10 members');

        $pending = $this->campus()->invitations()->where('status', 'pending')->firstOrFail();
        $expired = $this->campus()->invitations()->where('status', 'expired')->firstOrFail();
        $this->post(self::INDEPENDENT."/invitations/{$pending->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->from(self::INDEPENDENT)->post(self::INDEPENDENT."/invitations/{$expired->id}/cancel")->assertSessionHasErrors('invitation');
    }

    public function test_invitations_expire_after_seven_days(): void
    {
        $pending = $this->campus()->invitations()->where('status', 'pending')->firstOrFail();
        $pending->update(['expires_at' => '2026-10-12 09:00:00']);

        $this->as('aya')->get(self::INDEPENDENT)->assertOk();
        $this->assertSame('expired', $pending->fresh()->status);
    }

    public function test_the_leader_cannot_be_removed_and_a_removed_members_open_tasks_are_unassigned(): void
    {
        $this->as('aya')->from(self::INDEPENDENT)->post(self::INDEPENDENT.'/members/'.$this->user('aya')->id.'/remove')->assertSessionHasErrors('member');

        $salma = $this->user('salma');
        $this->post(self::INDEPENDENT."/members/{$salma->id}/remove")->assertSessionHas('team_status', 'Salma Nabil was removed. Their finished work stays credited.');
        $this->assertFalse($this->campus()->teams()->first()->members()->where('users.id', $salma->id)->exists());
        $this->assertSame(0, Task::whereIn('team_id', $this->campus()->teams()->pluck('id'))->where('assignee_id', $salma->id)->where('status', '!=', 'done')->count());

        // Removed members lose access.
        $this->actingAs($salma)->get(self::INDEPENDENT)->assertNotFound();
    }

    public function test_a_leader_transfers_leadership_and_then_leaves(): void
    {
        $malek = $this->user('malek');
        $this->as('aya')->post(self::INDEPENDENT.'/leave-project', ['confirmed' => 1])->assertForbidden();
        $this->from(self::INDEPENDENT)->post(self::INDEPENDENT.'/leadership', ['member' => $this->user('aya')->id, 'confirmed' => 1])->assertSessionHasErrors('member');
        $this->from(self::INDEPENDENT)->post(self::INDEPENDENT.'/leadership', ['member' => $malek->id])->assertSessionHasErrors('confirmed');
        $this->post(self::INDEPENDENT.'/leadership', ['member' => $malek->id, 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame($malek->id, $this->campus()->teams()->first()->leader_id);
        $this->assertSame($malek->id, $this->campus()->owner_id);

        // The old leader is a member like any other now.
        $this->post(self::INDEPENDENT.'/leadership', ['member' => $malek->id, 'confirmed' => 1])->assertForbidden();
        $this->post(self::INDEPENDENT.'/leave-project', ['confirmed' => 1])->assertRedirect();
        $this->get(route('student.projects.index'))->assertOk()->assertSee('Your finished work stays credited to you.');
        $this->get(self::INDEPENDENT)->assertNotFound();
    }

    public function test_members_see_a_restriction_and_the_server_refuses_leader_actions(): void
    {
        $this->as('malek')->get(self::INDEPENDENT)
            ->assertOk()
            ->assertSee('Only the project leader, Aya Hassan, can manage members and invitations.')
            ->assertDontSee('Send invitation');

        $karim = JoinRequest::firstOrFail();
        $this->post(self::INDEPENDENT.'/invitations', ['identifier' => 'rana.samir'])->assertForbidden();
        $this->post(self::INDEPENDENT."/join-requests/{$karim->id}/approve")->assertForbidden();
        $this->post(self::INDEPENDENT.'/members/'.$this->user('salma')->id.'/remove')->assertForbidden();
    }

    public function test_someone_with_the_code_sees_a_limited_preview_and_can_ask_to_join(): void
    {
        $this->as('dina')->get('/join/CNA-7Q4K')
            ->assertOk()
            ->assertSee('Campus Navigation App')
            ->assertSee('Aya Hassan leads this project')
            ->assertSee('Send join request')
            ->assertDontSee('Malek Mansour')
            ->assertDontSee('Wireframes');

        $this->post('/join/CNA-7Q4K', ['message' => 'I can help with the maps.'])->assertRedirect('/join/CNA-7Q4K');
        $this->assertTrue(JoinRequest::where('user_id', $this->user('dina')->id)->where('status', 'pending')->exists());
        $this->get('/join/CNA-7Q4K')->assertSee('Your request is waiting.');

        $this->as('aya')->get(self::INDEPENDENT)->assertSee('Dina Nasser')->assertSee('I can help with the maps.');
        $this->as('aya')->get('/student/dashboard')->assertSee('Dina Nasser asked to join Campus Navigation App');
        $this->get('/join/NOPE-0000')->assertNotFound();
    }

    public function test_an_invited_student_can_accept_from_the_dashboard(): void
    {
        $this->as('aya')->post(self::INDEPENDENT.'/invitations', ['identifier' => 'hany.wael']);
        $invitation = ProjectInvitation::where('identifier', 'hany.wael')->firstOrFail();

        $this->as('hany')->get('/student/dashboard')->assertSee('You’re invited to join Campus Navigation App');
        $this->get('/join/CNA-7Q4K')->assertSee('You’re invited to join.');
        $this->post("/join/CNA-7Q4K/invitations/{$invitation->id}/accept")->assertRedirect('/student/projects/'.$this->campus()->id.'/team');

        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->get(self::INDEPENDENT)->assertOk()->assertSee('5 of 10 members');

        // Someone else can't use Hany's invitation.
        $this->as('dina')->post("/join/CNA-7Q4K/invitations/{$invitation->id}/accept")->assertNotFound();
    }

    public function test_each_state_renders(): void
    {
        $this->as('aya')->get(self::ACADEMIC.'?state=empty')->assertOk()->assertSee('You’re not on a team yet.');
        $this->get(self::ACADEMIC.'?state=loading')->assertOk()->assertSee('Loading your team');
        $this->get(self::ACADEMIC.'?state=error')->assertOk()->assertSee('We couldn’t load your team.');
    }

    public function test_unknown_projects_and_other_peoples_projects_are_not_found(): void
    {
        $this->as('aya')->get('/student/projects/no-such-project/team')->assertNotFound();
        $this->as('laila')->get(self::INDEPENDENT)->assertNotFound();
        $this->as('laila')->post(self::INDEPENDENT.'/invitations', ['identifier' => 'rana.samir'])->assertNotFound();
    }

    private function latestNotification(string $who): ?string
    {
        return $this->user($who)->notifications()->latest('created_at')->first()?->data['message'];
    }

    public function test_the_people_involved_are_notified(): void
    {
        $this->as('malek')->post(self::ACADEMIC.'/leave', ['reason' => 'My schedule no longer overlaps with the team.']);
        $professor = User::where('email', 'professor@demo.milestone.test')->first();
        $this->assertSame('Malek Mansour asked to leave Team 1 on Software Engineering Capstone.', $professor->notifications()->first()?->data['message']);

        $this->as('aya')->post(self::INDEPENDENT.'/invitations', ['identifier' => 'nour.saleh@university.edu']);
        $this->assertStringContainsString('Aya Hassan invited you to join Campus Navigation App.', (string) $this->latestNotification('nour'));

        $request = $this->campus()->joinRequests()->where('status', 'pending')->firstOrFail();
        $this->post(self::INDEPENDENT."/join-requests/{$request->id}/approve");
        $this->assertSame('Aya Hassan approved your request. You joined Campus Navigation App.', $this->latestNotification('karim'));
    }

    public function test_notifications_follow_the_channels_chosen_on_the_profile(): void
    {
        $professor = User::where('email', 'professor@demo.milestone.test')->first();
        $professor->forceFill(['preferences' => ['notifications' => ['team_requests' => ['in_app' => false, 'email' => false]]]])->save();

        $this->as('malek')->post(self::ACADEMIC.'/leave', ['reason' => 'My schedule no longer overlaps with the team.']);

        $this->assertSame(0, $professor->notifications()->count());
        $this->assertSame(['mail'], (new \App\Notifications\AcademicUpdate('Hi', '/', 'feedback'))->via(new User(['preferences' => ['notifications' => ['feedback' => ['in_app' => false, 'email' => true]]]])));
    }

    /** Lets the capstone's formation close in the given mode and returns the roster students without a team (TEAM-4). */
    private function closeFormationWith(string $mode, int $min = 2, int $max = 4): \Illuminate\Support\Collection
    {
        $this->forming();
        $project = $this->capstone();
        $project->update(['leftover_mode' => $mode, 'team_min' => $min, 'team_max' => $max]);
        $onTeams = $project->teams()->with('members')->get()->flatMap->members->pluck('id');
        $waiting = $project->students()->whereNotIn('users.id', $onTeams)->pluck('users.id');
        $project->update(['formation_deadline' => '2026-10-01']);
        \Illuminate\Support\Facades\Notification::fake();

        return $waiting;
    }

    public function test_in_auto_mode_students_without_a_team_are_placed_when_formation_closes(): void
    {
        $waiting = $this->closeFormationWith('auto');
        $this->assertNotEmpty($waiting);

        $result = app(\App\Services\TeamService::class)->lock($this->capstone());

        $project = $this->capstone();
        $members = $project->teams()->with('members')->get()->flatMap->members->pluck('id');
        $this->assertSame($waiting->count(), $result['placed'] + $result['unplaced']);
        $this->assertSame($result['placed'], $waiting->intersect($members)->count());
        foreach ($project->teams()->withCount('members')->get() as $team) {
            $this->assertLessThanOrEqual(4, $team->members_count, $team->name.' is over the maximum');
        }
        \Illuminate\Support\Facades\Notification::assertSentTo($project->professor, \App\Notifications\AcademicUpdate::class);
        $this->assertNull(app(\App\Services\TeamService::class)->lock($this->capstone()), 'Formation locks once per deadline.');
    }

    public function test_in_manual_mode_nobody_is_moved_and_the_professor_is_told_who_needs_a_team(): void
    {
        $waiting = $this->closeFormationWith('manual');
        $before = \Illuminate\Support\Facades\DB::table('team_user')->count();

        $this->as('aya')->get(self::ACADEMIC)->assertOk();

        $this->assertSame($before, \Illuminate\Support\Facades\DB::table('team_user')->count());
        $professor = $this->capstone()->professor;
        \Illuminate\Support\Facades\Notification::assertSentTo($professor, \App\Notifications\AcademicUpdate::class,
            fn ($notification) => str_contains($notification->message, $waiting->count().' still need a team'));
    }

    public function test_new_teams_are_only_formed_when_they_reach_the_minimum(): void
    {
        // Teams of exactly three and every existing team full, so the rest can only form new teams of three.
        $waiting = $this->closeFormationWith('auto', 3, 3);
        $full = $this->capstone()->teams()->withCount('members')->get()->every(fn ($team) => $team->members_count >= 3);

        $result = app(\App\Services\TeamService::class)->lock($this->capstone());

        if ($full) {
            $this->assertSame($waiting->count() % 3, $result['unplaced']);
        }
        foreach ($this->capstone()->teams()->withCount('members')->get() as $team) {
            $this->assertLessThanOrEqual(3, $team->members_count);
        }
        $this->assertSame($waiting->count(), $result['placed'] + $result['unplaced']);
    }

    public function test_the_scheduler_locks_teams(): void
    {
        $this->closeFormationWith('auto');
        $this->artisan('teams:lock')->assertSuccessful();
        $this->assertSame('2026-10-01', $this->capstone()->settings['teams_locked_for']);
    }
}
