<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRequestTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $steps = collect($this->input('steps', []))
            ->filter(fn ($s) => is_array($s) && (trim((string) ($s['name'] ?? '')) !== '' || ! empty($s['approver_id'])))
            ->values()
            ->all();
        $this->merge(['steps' => $steps]);
    }

    public function rules(): array
    {
        return [
            'sla_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'steps' => ['required', 'array', 'min:1', 'max:8'],
            'steps.*.name' => ['required', 'string', 'max:80'],
            'steps.*.approver_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    public function attributes(): array
    {
        return ['steps.*.name' => 'step name', 'steps.*.approver_id' => 'approver', 'sla_hours' => 'waiting limit'];
    }
}
