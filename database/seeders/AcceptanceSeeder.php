<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * The acceptance dataset of NFR-06: 500 students, 20 professors and 50 projects. Use it in a separate, empty database,
 * then run "php artisan acceptance:measure". See docs/operations.md.
 */
class AcceptanceSeeder extends Seeder
{
    public const STUDENTS = 500;

    public const PROFESSORS = 20;

    public const PROJECTS = 50;

    private const DOMAIN = '@load.milestone.test';

    public function run(): void
    {
        if (app()->environment('production') || User::exists()) {
            throw new RuntimeException('Use an empty database that isn’t in production for the acceptance dataset.');
        }

        DB::transaction(function () {
            $professors = $this->people('professor', 'Professor', self::PROFESSORS);
            $students = $this->people('student', 'Student', self::STUDENTS)->chunk(intdiv(self::STUDENTS, self::PROFESSORS))->values();
            $courses = $professors->map(fn (User $professor, int $index) => $this->course($professor, $students[$index], $index));

            for ($number = 0; $number < self::PROJECTS; $number++) {
                $slot = $number % self::PROFESSORS;
                $this->project($courses[$slot], $professors[$slot], $students[$slot]->values(), $number + 1);
            }
        });
    }

    /** @return Collection<int, User> */
    private function people(string $name, string $role, int $count): Collection
    {
        $password = Hash::make(config('demo.password'));
        foreach (array_chunk(range(1, $count), 100) as $numbers) {
            User::insert(array_map(fn (int $number) => [
                'name' => ucfirst($name).' '.$number, 'first_name' => ucfirst($name), 'last_name' => (string) $number, 'email' => $name.$number.self::DOMAIN,
                'role' => $role, 'status' => 'active', 'password' => $password, 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ], $numbers));
        }

        return User::where('role', $role)->orderBy('id')->get()->values();
    }

    /** @param  Collection<int, User>  $students */
    private function course(User $professor, Collection $students, int $index): Course
    {
        $course = Course::create(['professor_id' => $professor->id, 'code' => 'LT '.(100 + $index), 'name' => 'Load test course '.($index + 1), 'semester' => 'Acceptance',
            'starts_on' => now()->subMonth(), 'ends_on' => now()->addMonths(3), 'project_allowance' => 3, 'is_active' => true]);
        DB::table('course_user')->insert($students->map(fn (User $student) => ['course_id' => $course->id, 'user_id' => $student->id, 'role' => 'student'])->values()->all());

        return $course;
    }

    /** @param  Collection<int, User>  $students */
    private function project(Course $course, User $professor, Collection $students, int $number): void
    {
        $project = Project::create([
            'course_id' => $course->id, 'professor_id' => $professor->id, 'type' => 'academic', 'title' => 'Load test project '.$number, 'description' => 'Part of the acceptance dataset.',
            'total_grade' => 100, 'team_min' => 3, 'team_max' => 5, 'formation_deadline' => now()->subWeek(), 'leftover_mode' => 'manual', 'status' => 'active', 'published_at' => now()->subWeeks(3),
            'settings' => ['teams_locked_for' => now()->subWeek()->format('Y-m-d')],
        ]);
        DB::table('project_user')->insert($students->map(fn (User $student) => ['project_id' => $project->id, 'user_id' => $student->id, 'permission' => 'student'])->all());
        $milestones = collect(['Proposal' => 30, 'Design' => 60, 'Final demo' => 85])->map(fn (int $days, string $name) => $project->milestones()->create([
            'name' => $name, 'due_at' => now()->addDays($days), 'deliverable_types' => ['file', 'link'], 'weight' => $name === 'Final demo' ? 40 : 30, 'position' => $project->milestones()->count(),
        ]))->values();

        foreach ($students->chunk(5)->values() as $index => $members) {
            $this->team($project, $milestones[0], $professor, $members->values(), $index + 1);
        }
    }

    /** @param  Collection<int, User>  $members */
    private function team(Project $project, Milestone $milestone, User $professor, Collection $members, int $number): void
    {
        $leader = $members->first();
        $team = Team::create(['project_id' => $project->id, 'name' => 'Team '.$number, 'leader_id' => $leader->id, 'leader_assigned_by' => $professor->id]);
        $team->members()->attach($members->pluck('id'));
        $statuses = ['to_do', 'in_progress', 'in_review', 'done'];
        DB::table('tasks')->insert(array_map(fn (int $task) => [
            'team_id' => $team->id, 'assignee_id' => $members[$task % $members->count()]->id, 'created_by' => $professor->id, 'title' => 'Task '.$task, 'official' => true,
            'status' => $statuses[$task % 4], 'priority' => 'medium', 'due_at' => now()->addDays($task * 3), 'created_at' => now(), 'updated_at' => now(),
        ], range(1, 8)));
        Submission::create(['team_id' => $team->id, 'milestone_id' => $milestone->id, 'status' => 'Submitted', 'revision' => 1])
            ->versions()->create(['number' => 1, 'submitter_id' => $leader->id, 'links' => ['https://example.com/report']]);
    }
}
