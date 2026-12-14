<?php

namespace App\Http\Controllers;

use App\Services\ProfessorDashboard;
use App\Support\CurrentUser;
use App\Support\ZinaDemoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfessorDashboardController extends Controller
{
    public function show(Request $request, ZinaDemoData $demo, ProfessorDashboard $dashboard): View|RedirectResponse
    {
        $professor = CurrentUser::get();
        if (! $professor) {
            return redirect()->guest(route('login'));
        }

        $state = $demo->state($request);
        $data = $dashboard->build($professor, empty: $state === 'empty');

        // A professor with no active projects starts on the empty state.
        if ($state === 'populated' && $data['projects'] === []) {
            $state = 'empty';
        }

        return view('zina.professor-dashboard.show', [
            'state' => $state,
            'dashboard' => $data,
        ]);
    }
}
