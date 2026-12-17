<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\TaIssue;
use App\Models\User;
use App\Notifications\TaIssueReported;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TaIssueController extends Controller
{
    public function index(Request $request): View
    {
        $ta = $this->actor($request);
        $projects = $this->projectsFor($ta, $request);
        $issues = TaIssue::query()->with(['project', 'reporter', 'comments.author'])
            ->where('reporter_id', $ta->id)->latest()->get();

        return view('ta.issues', compact('issues', 'projects'));
    }

    public function store(Request $request): RedirectResponse
    {
        $ta = $this->actor($request);
        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $project = $this->projectsFor($ta, $request)->firstWhere('id', (int) $data['project_id']);
        abort_unless($project, 403);

        $description = trim($data['description']);
        $title = Str::limit(trim(Str::before(preg_split('/[.!?\n]/', $description)[0] ?? $description, '\n')), 120, '');
        $issue = TaIssue::create([
            'project_id' => $project->id,
            'reporter_id' => $ta->id,
            'title' => $title ?: 'Project issue',
            'description' => $description,
            'priority' => 'medium',
        ]);
        $issue->comments()->create(['author_id' => $ta->id, 'body' => 'Issue reported.']);

        if ($project->professor) {
            Notification::send($project->professor, new TaIssueReported($issue));
        }

        return redirect()->route('ta.issues')->with('status', 'Issue sent to the project professor.');
    }

    public function comment(Request $request, TaIssue $issue): RedirectResponse
    {
        $ta = $this->actor($request);
        abort_unless($issue->reporter_id === $ta->id, 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $issue->comments()->create(['author_id' => $ta->id, 'body' => trim($data['body'])]);

        if ($issue->project->professor) {
            Notification::send($issue->project->professor, new TaIssueReported($issue));
        }

        return redirect()->route('ta.issues', ['issue' => $issue->id])->with('status', 'Update added.');
    }

    private function actor(Request $request): User
    {
        if ($request->user()) {
            abort_unless(Navigation::normalise((string) $request->user()->role) === 'ta', 403);

            return $request->user();
        }

        abort_unless(app()->environment('local') && Navigation::role() === 'ta', 403);
        $account = collect(config('demo.accounts'))->first(fn (array $item) => Navigation::normalise($item['role']) === 'ta');

        return User::query()->where('email', $account['email'] ?? '')->firstOrFail();
    }

    private function projectsFor(User $ta, Request $request)
    {
        $query = Project::query()->with('professor')->where('status', 'active')->orderBy('title');

        if (! $request->user() && app()->environment('local')) {
            return $query->get();
        }

        return $query->where(function ($projects) use ($ta) {
            $projects->whereHas('course.taAssignments', fn ($users) => $users->whereKey($ta->id))
                ->orWhereHas('assignedTAs', fn ($users) => $users->whereKey($ta->id));
        })->get();
    }
}
