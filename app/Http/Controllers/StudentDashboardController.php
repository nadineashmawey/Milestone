<?php

namespace App\Http\Controllers;

use App\Services\StudentDashboard;
use App\Services\StudentProjects;
use App\Support\ZinaDemoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class StudentDashboardController extends Controller
{
    public function show(Request $request, ZinaDemoData $demo, StudentProjects $projects, StudentDashboard $dashboard): View|RedirectResponse
    {
        $student = $projects->viewer();
        if (! $student) {
            return redirect()->guest(route('login'));
        }

        $state = $demo->state($request);
        $data = $dashboard->build($student, empty: $state === 'empty');

        // A student with no projects yet starts on the empty state.
        if ($state === 'populated' && $data['projects'] === [] && $data['actions'] === []) {
            $state = 'empty';
        }

        $independent = $student->project_type === 'independent';

        return view('zina.student-dashboard.show', [
            'state' => $state,
            // The welcome tour opens on the first visit, and again from the Profile page.
            'tour' => in_array($state, ['populated', 'empty'], true) && ($request->boolean('tour') || ! ($student->preferences['tour_seen'] ?? false)),
            'dashboard' => $data,
            'independent' => $independent,
            'joinHref' => route('projects.join.code'),
            'projectsHref' => $demo->link('student.projects.index'),
            'createHref' => $demo->link('student.projects.create'), // FR-14: any student
        ]);
    }

    /**
     * Upcoming deadlines as a file for Google Calendar, Outlook or Apple Calendar.
     */
    public function calendar(StudentProjects $projects, StudentDashboard $dashboard): Response
    {
        $student = $projects->viewer();
        abort_if($student === null, 403);

        return response($dashboard->calendar($student), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="milestone-deadlines.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
