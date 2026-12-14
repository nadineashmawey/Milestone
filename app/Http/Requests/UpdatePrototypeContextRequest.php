<?php

namespace App\Http\Requests;

use App\Support\ZinaDemoData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePrototypeContextRequest extends FormRequest
{
    /**
     * The dev role switcher stands in for sign-in outside production, so anyone viewing the demo may use it.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['sometimes', 'string', Rule::in(ZinaDemoData::ROLES)],
            'redirect' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
