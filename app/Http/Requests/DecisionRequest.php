<?php

namespace App\Http\Requests;

use App\Enums\Decision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(Decision::class)],
            'comment' => [
                Rule::requiredIf(fn () => in_array($this->input('decision'), ['reject', 'request_changes'], true)),
                'nullable', 'string', 'max:2000',
            ],
        ];
    }

    public function messages(): array
    {
        return ['comment.required' => 'A comment is required when you reject or ask for changes.'];
    }
}
