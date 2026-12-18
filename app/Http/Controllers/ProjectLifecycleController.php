<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Project;
use App\Services\ProjectLifecycle;
use App\Support\AcademicAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Completing, archiving, restoring and copying a project (FR-20, FR-23, FR-24). */
class ProjectLifecycleController extends Controller
{
    public function __construct(private ProjectLifecycle $lifecycle)
    {
    }

    public function complete(Request $request, Project $project): RedirectResponse
    {
        abort_unless(AcademicAccess::owns($request->user(), $project), 403);
        $request->validate(['confirmed' => ['accepted']]);
        $this->lifecycle->complete($request->user(), $project);

        return back()->with('success', $project->title.' is completed. Everyone can still read it, and its records are kept until '.$project->retention_until->format('F j, Y').'.');
    }

    public function archive(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeOwner($request, $project);
        $request->validate(['confirmed' => ['accepted']]);
        $this->lifecycle->archive($request->user(), $project);

        return back()->with('success', $project->title.' is archived. You can restore it at any time.');
    }

    public function restore(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeOwner($request, $project);
        $this->lifecycle->restore($request->user(), $project);

        return back()->with('success', $project->title.' is back in your projects.');
    }

    public function copy(Request $request, Project $project): RedirectResponse
    {
        abort_unless(AcademicAccess::owns($request->user(), $project), 403);
        $data = $request->validate(['course' => ['required', 'integer', Rule::exists('courses', 'id')
            ->where(fn ($query) => $query->whereIn('id', Course::forProfessor($request->user())->select('courses.id')))]]);
        $copy = $this->lifecycle->copy($request->user(), $project, Course::findOrFail($data['course']));

        return redirect()->route('professor.projects.edit', $copy)
            ->with('success', 'Copied as a draft, without students, teams or files. Check the dates, then publish.');
    }

    /** The professor who owns an academic project, or the leader of an independent one. */
    private function authorizeOwner(Request $request, Project $project): void
    {
        $user = $request->user();
        $allowed = $project->isIndependent()
            ? $project->teams()->where('leader_id', $user->id)->exists()
            : AcademicAccess::owns($user, $project);
        abort_unless($allowed, $project->isIndependent() ? 404 : 403);
    }
}
