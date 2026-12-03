<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delegation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'revoked_at' => 'datetime'];
    }

    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->whereNull('revoked_at')
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today);
    }

    public function isActive(): bool
    {
        $today = now()->startOfDay();

        return $this->revoked_at === null
            && $this->starts_on->lte($today)
            && $this->ends_on->gte($today);
    }

    public function state(): string
    {
        if ($this->revoked_at !== null) {
            return 'Revoked';
        }
        if ($this->ends_on->lt(now()->startOfDay())) {
            return 'Ended';
        }
        if ($this->starts_on->gt(now()->startOfDay())) {
            return 'Scheduled';
        }

        return 'Active';
    }
}
