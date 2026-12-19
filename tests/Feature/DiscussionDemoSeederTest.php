<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DiscussionDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DiscussionDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_run_twice_and_never_touches_existing_records(): void
    {
        $this->seed(DatabaseSeeder::class);
        $users = DB::table('users')->orderBy('id')->get()->toJson();
        $projects = DB::table('projects')->orderBy('id')->get()->toJson();
        $lastUser = (int) DB::table('users')->max('id');
        $lastProject = (int) DB::table('projects')->max('id');

        $this->seed(DiscussionDemoSeeder::class);
        $counts = $this->counts();
        $this->seed(DiscussionDemoSeeder::class);

        $this->assertSame($counts, $this->counts());
        $this->assertSame($users, DB::table('users')->where('id', '<=', $lastUser)->orderBy('id')->get()->toJson());
        $this->assertSame($projects, DB::table('projects')->where('id', '<=', $lastProject)->orderBy('id')->get()->toJson());
        $this->assertSame(0, User::withTrashed()->where('id', '>', $lastUser)->where('email', 'not like', '%@qa.milestone.test')->count());
        $this->assertSame(0, Project::withTrashed()->where('id', '>', $lastProject)->where('submission_key', 'not like', 'qa-demo-%')->count());
    }

    public function test_every_role_signs_in_and_blocked_accounts_do_not(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DiscussionDemoSeeder::class);

        foreach (['nadia.kamal' => 'admin.dashboard', 'layla.mansour' => 'professor.dashboard', 'youssef.gamal' => 'ta.dashboard', 'mazen.elgohary' => 'student.dashboard', 'lina.aziz' => 'student.dashboard'] as $name => $dashboard) {
            $this->post('/sign-in', ['email' => $name.'@qa.milestone.test', 'password' => config('demo.password')])->assertRedirect(route($dashboard));
            $this->get(route($dashboard))->assertOk();
            $this->post('/sign-out');
        }
        foreach (['bassel.hamdy', 'ramy.shaker', 'yara.helmy'] as $name) {
            $this->post('/sign-in', ['email' => $name.'@qa.milestone.test', 'password' => config('demo.password')]);
            $this->assertGuest();
        }
    }

    public function test_it_stops_instead_of_mixing_with_a_real_course(): void
    {
        $this->seed(DatabaseSeeder::class);
        $professor = User::where('role', 'Professor')->firstOrFail();
        Course::factory()->create(['code' => 'SWE 310', 'professor_id' => $professor->id]);
        $users = User::count();

        try {
            $this->seed(DiscussionDemoSeeder::class);
            $this->fail('The seeder should have stopped.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SWE 310', $e->getMessage());
        }

        $this->assertSame($users, User::count());
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    }
}
