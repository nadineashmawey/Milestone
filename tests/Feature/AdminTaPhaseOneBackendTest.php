<?php

namespace Tests\Feature;

use App\Jobs\SendAnnouncementDelivery;
use App\Models\User;
use App\Support\ZinaDemoData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminTaPhaseOneBackendTest extends TestCase
{
    use RefreshDatabase;

    private function asRole(string $role): static
    {
        return $this->withSession([ZinaDemoData::SESSION_KEY => ['context' => ['role' => $role]]]);
    }

    public function test_admin_can_store_a_valid_announcement(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'Admin', 'status' => 'active']);
        User::factory()->create(['role' => 'Student', 'status' => 'active']);
        $response = $this->actingAs($admin)->postJson(route('admin.announcements.store'), [
            'title' => 'Schedule reminder',
            'message' => 'Submit your milestone before the deadline.',
            'audiences' => ['Students'],
            'channels' => ['In-app', 'Email'],
            'delivery' => 'now',
            'schedule_time' => null,
            'recipient_count' => 452,
        ]);

        $response->assertCreated()
            ->assertJsonPath('announcement.status', 'Sending')
            ->assertJsonPath('announcement.email_delivery', 'Queued for university email delivery');
        $this->assertDatabaseCount('announcements', 1);
        Queue::assertPushed(SendAnnouncementDelivery::class);
    }

    public function test_announcement_rejects_an_invalid_schedule(): void
    {
        $admin = User::factory()->create(['role' => 'Admin', 'status' => 'active']);
        $this->actingAs($admin)->postJson(route('admin.announcements.store'), [
            'title' => 'Invalid schedule', 'message' => 'Test', 'audiences' => ['Students'],
            'channels' => ['In-app'], 'delivery' => 'schedule',
            'schedule_time' => now()->subMinute()->toIso8601String(), 'recipient_count' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('schedule_time');
    }

    public function test_ta_demo_state_is_validated_and_persists_in_session(): void
    {
        $snapshot = [['title' => 'Review ERD', 'team' => 'Team 3']];
        $this->asRole('ta')->putJson(route('ta.demo-state.store', 'tasks'), ['snapshot' => $snapshot])
            ->assertOk()->assertJson(['saved' => true]);
        $this->asRole('ta')->getJson(route('ta.demo-state.show', 'tasks'))
            ->assertOk()->assertJsonPath('snapshot.0.title', 'Review ERD');
    }

    public function test_role_middleware_protects_phase_one_endpoints(): void
    {
        $student = User::factory()->create(['role' => 'Student']);
        $this->actingAs($student)->postJson(route('admin.announcements.store'), [])->assertForbidden();
        $this->asRole('student')->putJson(route('ta.demo-state.store', 'tasks'), ['snapshot' => []])->assertForbidden();
    }
}
