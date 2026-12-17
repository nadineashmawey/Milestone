<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('adjustments'))) {
            $this->merge(['adjustments' => array_filter($this->input('adjustments'), fn ($entry) => ! is_array($entry) || ($entry['amount'] ?? null) !== null || ($entry['reason'] ?? null) !== null)]);
        }
        if (is_array($this->input('scores'))) {
            $this->merge(['scores' => array_filter($this->input('scores'), fn ($score) => $score !== null)]);
        }
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['draft', 'comment', 'reviewed', 'resubmit', 'approve', 'finalize'])],
            'revision' => ['required', 'integer', 'min:0'], 'version_id' => ['required', 'integer'],
            'feedback' => ['nullable', 'string', 'max:5000'],
            'grade' => ['nullable', 'numeric', 'decimal:0,1', 'min:0'],
            'scores' => ['nullable', 'array', 'max:20'], 'scores.*' => ['required', 'numeric', 'decimal:0,1', 'min:0'],
            'adjustments' => ['nullable', 'array', 'max:20'],
            'adjustments.*' => ['array:amount,reason'],
            'adjustments.*.amount' => ['required', 'numeric', 'decimal:0,1'],
            'adjustments.*.reason' => ['required', 'string', 'max:2000'],
            'confirmed' => [Rule::requiredIf(in_array($this->input('action'), ['finalize', 'approve', 'resubmit'])), 'accepted'],
        ];
    }
}
