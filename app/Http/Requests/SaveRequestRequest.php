<?php

namespace App\Http\Requests;

use App\Models\RequestType;
use Illuminate\Foundation\Http\FormRequest;

/** Validates a new request or a revision; the data rules come from the request type's fields. */
class SaveRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function requestType(): RequestType
    {
        $type = $this->route('requestType') ?? $this->route('approvalRequest')?->type;

        return $type;
    }

    public function rules(): array
    {
        return array_merge([
            'title' => ['required', 'string', 'max:160'],
            'note' => ['nullable', 'string', 'max:1000'],
            'data' => ['required', 'array'],
        ], $this->requestType()->validationRules());
    }

    public function attributes(): array
    {
        return $this->requestType()->validationAttributes();
    }

    /** @return array<string, mixed> only the fields the type defines */
    public function fieldData(): array
    {
        $data = [];
        foreach ($this->requestType()->fields as $field) {
            $data[$field['key']] = $this->validated('data.'.$field['key']);
        }

        return $data;
    }
}
