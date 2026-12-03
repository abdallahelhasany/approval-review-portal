<?php

namespace App\Services;

use App\Models\RequestType;

class VersionDiffer
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return list<array{key: string, label: string, old: ?string, new: ?string}>
     */
    public function diff(RequestType $type, string $oldTitle, array $old, string $newTitle, array $new): array
    {
        $changes = [];
        if ($oldTitle !== $newTitle) {
            $changes[] = ['key' => '_title', 'label' => 'Title', 'old' => $oldTitle, 'new' => $newTitle];
        }

        $keys = array_values(array_unique(array_merge(
            array_column($type->fields, 'key'),
            array_keys($old),
            array_keys($new),
        )));

        foreach ($keys as $key) {
            $a = $this->normalise($old[$key] ?? null);
            $b = $this->normalise($new[$key] ?? null);
            if ($a !== $b) {
                $changes[] = ['key' => $key, 'label' => $type->fieldLabel($key), 'old' => $a, 'new' => $b];
            }
        }

        return $changes;
    }

    private function normalise(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        }

        return trim((string) $value);
    }
}
