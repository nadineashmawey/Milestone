<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreAcademicSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && strtolower($this->user()->role) === 'student';
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('links'))) {
            $this->merge(['links' => array_values(array_filter($this->input('links'), fn ($link) => $link !== null && $link !== ''))]);
        }
    }

    public function rules(): array
    {
        return [
            'team_id' => ['required', 'integer'], 'milestone_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
            'files' => ['required_without:links', 'array', 'max:10'],
            'files.*' => ['required', File::types(['pdf', 'docx', 'xlsx', 'pptx', 'txt', 'csv', 'png', 'jpg', 'jpeg', 'zip'])->max('25mb'),
                'extensions:pdf,docx,xlsx,pptx,txt,csv,png,jpg,jpeg,zip'],
            'links' => ['required_without:files', 'array', 'max:10'],
            'links.*' => ['required', 'url:http,https', 'max:2000'],
        ];
    }
}
