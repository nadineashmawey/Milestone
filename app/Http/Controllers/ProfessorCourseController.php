<?php

namespace App\Http\Controllers;

use App\Models\AssistantSource;
use App\Models\Course;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfessorCourseController extends Controller
{
    public function index(Request $request): View
    {
        // The professor's courses and their projects come from the database.
        $courses = Course::forProfessor($request->user())->with('members')
            ->with(['projects' => fn ($query) => $query->ownedBy($request->user())->with('teams.members')->withCount(['teams', 'milestones'])->orderBy('created_at')])
            // Highest course code first, the order the page always listed them in (CS 490, CS 342, CS 210).
            ->orderByDesc('code')
            ->get()
            ->mapWithKeys(fn (Course $course) => [Str::slug($course->code, '') => [
                'code' => $course->code,
                'name' => $course->name,
                'semester' => $course->semester,
                'tone' => $course->tone,
                'schedule' => $course->schedule ?? 'Schedule not assigned',
                'id' => $course->id,
                'studentCount' => $course->members->where('pivot.role', 'student')->count(),
                'taCount' => $course->members->where('pivot.role', 'ta')->count(),
                'unassignedCount' => $course->members->where('pivot.role', 'student')->filter(fn ($student) => $course->projects->flatMap->teams->every(fn ($team) => ! $team->members->contains('id', $student->id)))->count(),
                'students' => $course->members->where('pivot.role', 'student')->map(fn ($student) => ['name' => $student->name, 'email' => $student->email, 'team' => $course->projects->flatMap->teams->filter(fn ($team) => $team->members->contains('id', $student->id))->pluck('name')->implode(', ') ?: null])->all(),
                'projects' => $course->projects->map(fn (Project $project) => [
                    'title' => $project->title,
                    'teams' => $project->teams_count,
                    'milestones' => $project->milestones_count,
                    'totalGrade' => $project->total_grade ?? 0,
                    'status' => $project->status === 'active' ? 'Published' : $project->statusLabel(),
                    'tone' => $project->status === 'active' ? 'success' : 'neutral',
                    'href' => route('professor.projects.show', $project),
                ])->all(),
            ]])
            ->all();

        $selectedId = $request->query('course', array_key_first($courses));

        if (! is_string($selectedId) || ! isset($courses[$selectedId])) {
            $selectedId = array_key_first($courses);
        }

        return view('courses.index', [
            'courses' => $courses,
            'selectedId' => $selectedId,
            'materials' => $selectedId !== null ? AssistantSource::where('kind', 'material')->where('course_id', $courses[$selectedId]['id'])
                ->latest('id')->get(['id', 'title', 'file_name', 'size', 'state', 'failure', 'approved_at']) : collect(),
            'selectedCourse' => $selectedId !== null ? $courses[$selectedId] : null,
        ]);
    }

    public function export(Request $request, Course $course)
    {
        abort_unless(Course::forProfessor($request->user())->whereKey($course->id)->exists(), 403);

        return response()->streamDownload(function () use ($course) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Name', 'Email']);
            foreach ($course->members()->where('course_user.role', 'student')->orderBy('name')->cursor() as $student) {
                $safe = fn ($value) => preg_match('/^[=+@\-\t\r]/', $value) ? "'".$value : $value;
                fputcsv($file, [$safe($student->name), $safe($student->email)]);
            }
            fclose($file);
        }, 'course-'.$course->id.'-roster.csv', ['Content-Type' => 'text/csv']);
    }
}
