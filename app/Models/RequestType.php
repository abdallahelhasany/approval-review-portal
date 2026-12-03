<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RequestType extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalStep::class)->orderBy('position');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ApprovalRequest::class);
    }

    /** @return array<string, array<int, string>> keyed by "data.<field>" */
    public function validationRules(): array
    {
        $rules = [];
        foreach ($this->fields as $field) {
            $r = [($field['required'] ?? true) ? 'required' : 'nullable'];
            $r = array_merge($r, match ($field['type']) {
                'number' => ['numeric', 'min:0', 'max:100000000'],
                'date' => ['date'],
                'textarea' => ['string', 'max:5000'],
                'select' => ['string', 'in:'.implode(',', $field['options'] ?? [])],
                default => ['string', 'max:255'],
            });
            if (! empty($field['after_or_equal'])) {
                $r[] = 'after_or_equal:data.'.$field['after_or_equal'];
            }
            $rules['data.'.$field['key']] = $r;
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function validationAttributes(): array
    {
        $names = [];
        foreach ($this->fields as $field) {
            $names['data.'.$field['key']] = strtolower($field['label']);
        }

        return $names;
    }

    public function fieldLabel(string $key): string
    {
        foreach ($this->fields as $field) {
            if ($field['key'] === $key) {
                return $field['label'];
            }
        }

        return $key;
    }
}
