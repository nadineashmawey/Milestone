<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\TaWork;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** TA-2 (FR-77): the projects a professor assigned to this TA, with the access level and recent access changes. */
class TaAssignmentController extends Controller
{
    public function index(Request $request, TaWork $work): View
    {
        $ta = $request->user();
        $projects = $work->projects($ta)->each(fn (Project $project) => $project->setRelation(
            'assignedTAs',
            $project->participants()->where('users.id', $ta->id)->get(),
        ));

        $history = DB::table('audit_logs')->where('action', 'like', 'ta.assignment.%')
            ->where('subject_type', (new Project)->getMorphClass())
            ->whereIn('subject_id', $projects->pluck('id'))
            ->latest('created_at')->limit(10)->get();

        return view('ta.assignments', compact('projects', 'history'));
    }
}
