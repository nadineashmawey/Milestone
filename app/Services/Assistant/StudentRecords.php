<?php

namespace App\Services\Assistant;

use App\Models\Course;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Str;

/** Retrieves current account facts without putting student records in the shared vector index. */
final class StudentRecords
{
    /** @return list<array{title: string, label: string, text: string, href: string}> */
    public function retrieve(User $student, string $question): array
    {
        $student = User::find($student->id);
        if (! $student || strtolower($student->role) !== 'student' || $student->status !== 'active'
            || ! preg_match('/\b(my|mine|me|i|im)\b/iu', $question)) {
            return [];
        }

        $sources = [];
        if (preg_match('/\b(courses|classes|subjects)\b/iu', $question)) {
            $sources[] = $this->courses($student);
        }
        if (preg_match('/\bprojects\b/iu', $question)) {
            $sources[] = $this->projects($student);
        }

        return $sources;
    }

    private function courses(User $student): array
    {
        $query = Course::whereHas('members', fn ($members) => $members->where('users.id', $student->id)->where('course_user.role', 'student'));
        $total = $query->count();
        $courses = $query->orderBy('code')->orderBy('id')->limit(20)->get(['id', 'code', 'name']);

        return [
            'title' => 'Your enrolled courses', 'label' => 'Current enrollment records',
            'text' => "The signed-in student is enrolled in {$total} ".Str::plural('course', $total).".\n"
                .($total > 20 ? "Only the first 20 are listed here.\n" : '')
                .$courses->map(fn ($course) => '- '.$course->code.': '.$course->name)->implode("\n"),
            'href' => route('student.dashboard'),
        ];
    }

    private function projects(User $student): array
    {
        $query = Project::visibleToStudent($student);
        $total = $query->count();
        $projects = $query->with('course:id,code')->orderBy('title')->orderBy('id')->limit(20)
            ->get(['id', 'course_id', 'title', 'type', 'status']);

        return [
            'title' => 'Your projects', 'label' => 'Current project access records',
            'text' => "The signed-in student has access to {$total} ".Str::plural('project', $total).", including current and finished projects.\n"
                .($total > 20 ? "Only the first 20 are listed here. Open My Projects for the full list.\n" : '')
                .$projects->map(fn ($project) => '- '.$project->title.' ('.$project->type.', '.$project->statusLabel()
                    .($project->course ? ', '.$project->course->code : '').')')->implode("\n"),
            'href' => route('student.projects.index'),
        ];
    }
}
