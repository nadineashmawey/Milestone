<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesMilestoneSubmission;
use App\Rules\MatchesFileType;
use App\Services\MilestoneSubmissions;
use Illuminate\Foundation\Http\FormRequest;

class StoreMilestoneDraftRequest extends FormRequest
{
    use AuthorizesMilestoneSubmission;

    /**
     * One field per deliverable the milestone asks for, plus the checklist (FR-60, FR-76).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];
        foreach ($this->deliverables() as $field => $deliverable) {
            if ($deliverable['kind'] === 'file') {
                $extensions = array_intersect(MilestoneSubmissions::ALLOWED_EXTENSIONS, array_map(fn ($ext) => ltrim($ext, '.'), explode(',', $deliverable['accept'])));
                $rules[$field] = ['bail', 'required', 'file', 'extensions:'.implode(',', $extensions), 'max:'.MilestoneSubmissions::MAX_UPLOAD_KB, new MatchesFileType];
            } elseif ($deliverable['type'] === 'github') {
                $rules[$field] = ['required', 'string', 'max:255', 'url:https', 'regex:#^https://github\.com/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+/?$#'];
            } else {
                $rules[$field] = ['required', 'string', 'max:255', 'url:https'];
            }
        }

        return [
            ...$rules,
            'checklist' => ['required', 'array'],
            ...collect(MilestoneSubmissions::CHECKLIST)->keys()->mapWithKeys(fn ($key) => ['checklist.'.$key => ['accepted']])->all(),
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function deliverables(): array
    {
        return app(MilestoneSubmissions::class)->deliverables($this->milestone);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [];
        foreach ($this->deliverables() as $field => $deliverable) {
            $messages[$field.'.required'] = $deliverable['kind'] === 'file' ? 'Attach the '.strtolower($deliverable['label']).'.' : 'Add the '.strtolower($deliverable['label']).'.';
            $messages[$field.'.extensions'] = 'Use one of these file types: '.strtoupper(str_replace(['.', ','], ['', ', '], $deliverable['accept'] ?? '')).'.';
        }

        return [
            ...$messages,
            '*.file' => 'That upload didn’t arrive. Choose the file again.',
            '*.uploaded' => 'That upload didn’t arrive. Choose the file again; each file can be up to 25 MB.',
            '*.max' => 'Each file can be up to 25 MB. Compress it or split it into a ZIP.',
            '*.url' => 'Enter a full link that starts with https://.',
            'repository.regex' => 'Link to a GitHub repository, like https://github.com/team-1/capstone.',
            'checklist.required' => 'Confirm each item in the checklist before you submit.',
            'checklist.*.accepted' => 'Confirm this item before you submit.',
        ];
    }
}
