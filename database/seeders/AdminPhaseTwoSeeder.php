<?php

namespace Database\Seeders;

use App\Models\ApprovedEmailDomain;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Role;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminPhaseTwoSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Student', 'Professor', 'TA', 'Admin'] as $label) {
            Role::firstOrCreate(['name' => strtolower($label)], ['label' => $label]);
        }

        foreach (User::all() as $user) {
            $role = Role::where('name', strtolower($user->role))->first();
            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id => ['assigned_at' => now()]]);
            }
        }

        foreach (config('demo.university_domains', ['miuegypt.edu.eg']) as $domain) {
            ApprovedEmailDomain::firstOrCreate(['domain' => strtolower($domain)], ['is_active' => true]);
        }

        $semesters = [
            ['name' => 'Fall 2026', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-20', 'status' => 'active'],
            ['name' => 'Spring 2026', 'starts_on' => '2026-01-12', 'ends_on' => '2026-05-15', 'status' => 'completed'],
            ['name' => 'Fall 2025', 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-20', 'status' => 'archived'],
        ];
        foreach ($semesters as $attributes) {
            Semester::updateOrCreate(['name' => $attributes['name']], $attributes);
        }

        $active = Semester::where('status', 'active')->first();
        $professor = User::whereRaw('LOWER(role) = ?', ['professor'])->first();
        $ta = User::whereRaw('LOWER(role) = ?', ['ta'])->first();
        if (! $active || ! $professor) {
            return;
        }

        foreach (Course::all() as $course) {
            $course->update([
                'default_capacity' => $course->default_capacity ?: 30,
                'project_allowance' => min(3, $course->project_allowance ?: 3),
                'is_active' => true,
            ]);
            $course->eligibleProfessors()->syncWithoutDetaching([$professor->id]);
            $offering = CourseOffering::firstOrCreate(
                ['course_id' => $course->id, 'semester_id' => $active->id],
                ['capacity' => $course->default_capacity, 'project_allowance' => $course->project_allowance],
            );
            $offering->professors()->syncWithoutDetaching([$professor->id]);
            if ($ta) {
                $offering->teachingAssistants()->syncWithoutDetaching([$ta->id]);
            }
        }
    }
}
