<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TaAssignmentController extends Controller
{
    public function index(Request $request): View
    {
        $ta = $request->user();
        if (! $ta) {
            abort_unless(app()->environment('local') && Navigation::role() === 'ta', 403);
            $account = collect(config('demo.accounts'))->first(fn (array $item) => Navigation::normalise($item['role']) === 'ta');
            $ta = User::query()->where('email', $account['email'] ?? '')->firstOrFail();
        }
        abort_unless(Navigation::normalise((string) $ta->role) === 'ta' && $ta->status === 'active', 403);

        $projects = Project::query()
            ->whereHas('course.taAssignments', fn ($users) => $users->whereKey($ta->id))
            ->whereHas('assignedTAs', fn ($users) => $users->whereKey($ta->id))
            ->with(['course', 'professor', 'teams', 'assignedTAs' => fn ($users) => $users->whereKey($ta->id)])
            ->orderBy('title')->get();

        $history = DB::table('audit_logs')->where('action', 'like', 'ta.assignment.%')
            ->latest('created_at')->limit(10)->get();

        return view('ta.assignments', compact('projects', 'history'));
    }
}
