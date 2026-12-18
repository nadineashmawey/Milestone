<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\SupportSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * FR-91: the Admin opens a project to help someone. The reason is logged, the page only reads, and access ends by itself.
 * Grades, feedback, files and chat stay out of it: the Admin has no role in project decisions.
 */
class AdminSupportController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(SupportSession::with(['project:id,title,deleted_at', 'admin:id,name'])->latest()->limit(10)->get()
            ->map(fn (SupportSession $session) => [
                'project' => $session->project?->title ?? 'Deleted project',
                'admin' => $session->admin?->name,
                'reason' => $session->reason,
                'started' => $session->created_at->display('M j, g:i A'),
                'open' => $session->isOpen(),
                'url' => $session->isOpen() && $session->admin_id === auth()->id() ? route('admin.support.show', $session) : null,
            ]));
    }

    public function store(Request $request, int $project): JsonResponse
    {
        $project = Project::withTrashed()->findOrFail($project);
        $data = $request->validate([
            'reason' => ['required', Rule::in(SupportSession::REASONS)],
            'details' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $session = SupportSession::create($data + [
            'project_id' => $project->id, 'admin_id' => $request->user()->id, 'expires_at' => now()->addMinutes(SupportSession::MINUTES),
        ]);
        AuditLog::record($request->user(), 'project.support_opened', $project, $data);

        return response()->json(['url' => route('admin.support.show', $session)], 201);
    }

    public function show(Request $request, SupportSession $session): View|RedirectResponse
    {
        abort_unless($session->admin_id === $request->user()->id, 403);
        if (! $session->isOpen()) {
            return redirect()->route('admin.projects')->with('status', 'That support session has ended. Start a new one to open the project again.');
        }
        $project = $session->project->load(['course', 'professor', 'owner', 'milestones', 'teams.members', 'teams.leader', 'teams.tasks', 'teachingAssistants']);

        return view('admin.support', compact('session', 'project') + [
            'history' => AuditLog::with('actor:id,name')->where('subject_type', $project->getMorphClass())->where('subject_id', $project->id)
                ->latest('created_at')->latest('id')->limit(15)->get(),
        ]);
    }

    public function end(Request $request, SupportSession $session): RedirectResponse
    {
        abort_unless($session->admin_id === $request->user()->id, 403);
        if (! $session->ended_at) {
            $session->update(['ended_at' => now()]);
            AuditLog::record($request->user(), 'project.support_closed', $session->project);
        }

        return redirect()->route('admin.projects')->with('status', 'Support session ended.');
    }
}
