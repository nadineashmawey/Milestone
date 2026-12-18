<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Database\Seeders\AcceptanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AcceptanceDatasetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dataset_has_the_size_the_srs_asks_for_and_works(): void
    {
        $this->seed(AcceptanceSeeder::class);
        $this->assertSame([500, 20, 50], [User::where('role', 'Student')->count(), User::where('role', 'Professor')->count(), Project::count()]);
        // FR-12: at most three projects in a course.
        $this->assertLessThanOrEqual(3, Project::selectRaw('count(*) as total')->groupBy('course_id')->pluck('total')->max());
        $student = User::where('email', 'student1@load.milestone.test')->firstOrFail();
        $this->actingAs($student)->get(route('student.projects.index'))->assertOk()->assertSee('Load test project');
    }

    public function test_it_refuses_a_database_that_has_people_in_it(): void
    {
        User::factory()->create();
        $this->expectException(RuntimeException::class);
        $this->seed(AcceptanceSeeder::class);
    }
}
