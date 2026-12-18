<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\User;
use App\Services\StudentProjects;
use App\Services\TeamService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Every Student Team action (FR-35–47). The action comes from the route name, e.g. student.team.accept.
 * Permissions are checked here on the server (FR-08); the page shows the same reasons next to each control.
 */
class TeamActionRequest extends FormRequest
{
    public ?User $student = null;

    public ?Project $project = null;

    public function action(): string
    {
        return Str::after((string) $this->route()->getName(), 'student.team.');
    }

    private function teams(): TeamService
    {
        return app(TeamService::class);
    }

    public function authorize(): bool
    {
        $projects = app(StudentProjects::class);
        $this->student = $projects->viewer() ?? throw new AuthenticationException;
        $this->project = $projects->find($this->student, (string) $this->route('project'));
        abort_if($this->project === null, 404);

        $this->teams()->tidy($this->project);
        $refusal = $this->teams()->refusal($this->project, $this->student, $this->action());
        if ($refusal !== null) {
            throw new AuthorizationException($refusal);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return match ($this->action()) {
            'send' => ['student' => ['required', Rule::in(array_map('strval', $this->teams()->classmates(
                $this->project, $this->student, app(StudentProjects::class)->teamOf($this->project, $this->student),
            )->pluck('id')->all()))]],
            'transfer-leadership' => ['member' => ['required', 'integer'], 'confirmed' => ['accepted']],
            'leave-project' => ['confirmed' => ['accepted']],
            'leave' => ['reason' => ['bail', 'required', 'string', 'min:10', 'max:500']],
            'invite' => ['identifier' => ['bail', 'required', 'string', 'max:150', 'regex:/^([^@\s]+@[^@\s]+\.[^@\s]+|[a-z0-9._-]{3,30})$/i']],
            'accept' => ['confirmed' => ['nullable', 'boolean']],
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $professor = $this->project?->professor?->name ?? 'your professor';

        return [
            'confirmed.accepted' => 'Tick the box to confirm.',
            'member.*' => 'Choose another member of the project.',
            'student.required' => 'Choose who to send a request to.',
            'student.in' => 'Choose a classmate from the list. They may already be on a team.',
            'reason.required' => "Tell {$professor} why you want to leave, in at least 10 characters.",
            'reason.min' => "Tell {$professor} why you want to leave, in at least 10 characters.",
            'reason.max' => 'Keep the reason to 500 characters or fewer.',
            'identifier.required' => 'Enter an email address or a username.',
            'identifier.regex' => 'Enter an email like name@university.edu or a username like omar.khaled.',
            'identifier.max' => 'That’s too long for an email address or username.',
        ];
    }

    /**
     * Rules that depend on the team's current state.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $problem = $this->teams()->problem($this->project, $this->student, $this->action(), $this->route('item'), $this->all());
            if ($problem !== null) {
                $validator->errors()->add(...$problem);
            }
        }];
    }
}
