<?php

namespace App\Http\Controllers;

use App\Http\Requests\TeamActionRequest;
use App\Models\ProjectInvitation;
use App\Services\StudentProjects;
use App\Services\TeamService;
use App\Support\ZinaDemoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentTeamController extends Controller
{
    public function __construct(private StudentProjects $projects, private TeamService $teams, private ZinaDemoData $demo)
    {
    }

    public function show(Request $request, string $project): View|RedirectResponse
    {
        $student = $this->projects->viewer();
        if (! $student) {
            return redirect()->guest(route('login'));
        }

        $model = $this->projects->find($student, $project);
        abort_if($model === null, 404);

        $team = $this->teams->page($model, $student);
        $refusals = collect(['accept', 'send', 'leave', 'withdraw-leave', 'invite', 'approve-join', 'remove-member'])
            ->mapWithKeys(fn ($action) => [$action => $this->teams->refusal($model, $student, $action)])
            ->all();

        return view('zina.team.show', [
            'state' => $this->demo->state($request),
            'team' => $team,
            'refusals' => $refusals,
            'confirm' => is_string($request->query('confirm')) ? $request->query('confirm') : '',
        ]);
    }

    /**
     * Every team action posts here. TeamActionRequest has already checked permission and validated the input.
     */
    public function act(TeamActionRequest $request, string $project, ?string $item = null): RedirectResponse
    {
        $message = $this->teams->apply($request->project, $request->student, $request->action(), $item, $request->validated());

        if ($request->action() === 'leave-project') {
            return redirect()->route('student.projects.index')->with('status', $message);
        }

        return redirect()->route('student.team.show', $project)->with('team_status', $message);
    }

    /** Where someone types the code a leader gave them (FR-46). */
    public function joinCode(Request $request): View|RedirectResponse
    {
        $student = $this->projects->viewer();
        if (! $student) {
            return redirect()->guest(route('login'));
        }
        $code = is_string($request->query('code')) ? trim($request->query('code')) : '';
        if ($code !== '' && $preview = $this->teams->preview($code, $student)) {
            return redirect()->route('projects.join', $preview['code']);
        }

        return view('zina.team.join-code', [
            'code' => $code,
            'error' => $code === '' ? null : 'No project uses this code. Check it with the person who sent it.',
        ]);
    }

    /**
     * FR-46: the limited preview someone sees with a project's join code or link, where they ask to join or
     * answer their invitation.
     */
    public function join(Request $request, string $code): View|RedirectResponse
    {
        $student = $this->projects->viewer();
        if (! $student) {
            return redirect()->guest(route('login'));
        }

        $preview = $this->teams->preview($code, $student);
        abort_if($preview === null, 404);

        return view('zina.team.join', ['preview' => $preview]);
    }

    public function requestToJoin(Request $request, string $code): RedirectResponse
    {
        $student = $this->projects->viewer();
        abort_if($student === null, 403);
        $preview = $this->teams->preview($code, $student);
        abort_if($preview === null, 404);

        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']], ['message.max' => 'Keep your message to 500 characters or fewer.']);

        if ($preview['is_member']) {
            return redirect()->route('student.team.show', $preview['project']->id);
        }
        if ($preview['is_finished']) {
            return back()->withErrors(['message' => 'This project is finished, so nobody new can join.']);
        }
        if ($preview['pending_request']) {
            return back()->withErrors(['message' => 'You already asked to join. '.($preview['leader'] ?? 'The leader').' will answer soon.']);
        }
        if ($preview['member_count'] >= $preview['capacity']) {
            return back()->withErrors(['message' => 'This project already has '.$preview['capacity'].' members, the most allowed.']);
        }

        $this->teams->requestToJoin($preview['project'], $student, $data['message'] ?? null);

        return redirect()->route('projects.join', $code)->with('join_status', 'Request sent. '.($preview['leader'] ?? 'The leader').' can approve or decline it.');
    }

    public function answerInvitation(Request $request, string $code, ProjectInvitation $invitation): RedirectResponse
    {
        $student = $this->projects->viewer();
        abort_if($student === null, 403);
        $preview = $this->teams->preview($code, $student);
        abort_if($preview === null || ! $preview['invitation']?->is($invitation), 404);

        $accept = $request->routeIs('projects.join.accept');
        if ($accept && $preview['is_finished']) {
            return back()->withErrors(['message' => 'This project is finished, so nobody new can join.']);
        }
        if ($accept && $preview['member_count'] >= $preview['capacity']) {
            return back()->withErrors(['message' => 'This project already has '.$preview['capacity'].' members, so the invitation can’t be accepted.']);
        }

        $message = $this->teams->answerInvitation($invitation, $student, $accept);

        return $accept
            ? redirect()->route('student.team.show', $invitation->project_id)->with('team_status', $message)
            : redirect()->route('student.dashboard')->with('status', $message);
    }
}
