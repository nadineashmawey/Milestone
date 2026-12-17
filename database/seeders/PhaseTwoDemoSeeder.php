<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;

class PhaseTwoDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || ! config('demo.enabled')) {
            return;
        }
        $professor = User::where('email', 'professor@demo.milestone.test')->firstOrFail();
        $student = User::where('email', 'student@demo.milestone.test')->firstOrFail();
        $ta = User::where('email', 'ta@demo.milestone.test')->firstOrFail();
        $course = Course::firstOrCreate(['code' => 'DEMO II'], ['professor_id' => $professor->id,
            'name' => 'Phase II demo course', 'semester' => 'Local demonstration',
            'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addMonths(4)->toDateString()]);
        $course->members()->syncWithoutDetaching([$student->id => ['role' => 'student'], $ta->id => ['role' => 'ta'], $professor->id => ['role' => 'professor']]);
        $project = Project::firstOrCreate(['course_id' => $course->id, 'title' => 'Backend demonstration'], [
            'professor_id' => $professor->id, 'type' => 'academic', 'status' => 'active',
            'description' => 'Fictional local records for testing uploads, reviews and deadlines.',
            'total_grade' => 100, 'team_min' => 1, 'team_max' => 4, 'published_at' => now(),
            'settings' => ['reminders' => true],
        ]);
        $project->participants()->syncWithoutDetaching([$student->id => ['permission' => 'student'], $ta->id => ['permission' => 'review']]);
        $project->milestones()->firstOrCreate(['position' => 0], ['name' => 'Demo report', 'weight' => 100,
            'points' => 100, 'due_at' => now()->addDays(7), 'deliverable_types' => ['file', 'link']]);
        $team = $project->teams()->firstOrCreate(['name' => 'Demo Team'], ['leader_id' => $student->id]);
        $team->members()->syncWithoutDetaching([$student->id]);
        Task::firstOrCreate(['team_id' => $team->id, 'title' => 'Write demonstration report'], [
            'assignee_id' => $student->id, 'status' => 'in_progress', 'due_at' => now()->addDays(3),
        ]);
        Task::firstOrCreate(['team_id' => $team->id, 'title' => 'Review requirements'], [
            'assignee_id' => $student->id, 'status' => 'done', 'due_at' => now()->subDay(),
        ]);
    }
}
