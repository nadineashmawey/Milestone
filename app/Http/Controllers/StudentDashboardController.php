<?php

namespace App\Http\Controllers;

use App\Services\StudentDashboard;
use App\Services\StudentProjects;
use App\Support\ZinaDemoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'dashboard' => $data,
            'independent' => $independent,
            'joinHref' => $demo->link('student.projects.index'),
            // Only independent accounts can create projects (ProjectController@create).
            'createHref' => $independent ? $demo->link('student.projects.create') : null,
        ]);
    }
}
