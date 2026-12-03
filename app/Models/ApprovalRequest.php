<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApprovalRequest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'waiting_since' => 'datetime',
            'overdue_flagged_at' => 'datetime',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(RequestType::class, 'request_type_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitter_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(RequestVersion::class)->orderBy('number');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(RequestStep::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(RequestEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function version(?int $number = null): ?RequestVersion
    {
        return $this->versions()->where('number', $number ?? $this->current_version)->first();
    }

    /** Steps of one version (default: the current one), in chain order. */
    public function stepsFor(?int $version = null)
    {
        return $this->steps()->where('version', $version ?? $this->current_version)->orderBy('position')->get();
    }

    public function currentStep(): ?RequestStep
    {
        if ($this->current_position === null) {
            return null;
        }

        return $this->steps()
            ->where('version', $this->current_version)
            ->where('position', $this->current_position)
            ->first();
    }

    public function isOverdue(): bool
    {
        return $this->status === RequestStatus::Pending
            && $this->waiting_since !== null
            && $this->waiting_since->copy()->addHours($this->type->sla_hours)->lte(now());
    }

    public function scopeWaitingOn(Builder $query, array $approverIds): Builder
    {
        return $query->where('status', RequestStatus::Pending->value)
            ->whereExists(function ($q) use ($approverIds) {
                $q->selectRaw('1')->from('request_steps')
                    ->whereColumn('request_steps.approval_request_id', 'approval_requests.id')
                    ->whereColumn('request_steps.version', 'approval_requests.current_version')
                    ->whereColumn('request_steps.position', 'approval_requests.current_position')
                    ->whereIn('request_steps.approver_id', $approverIds ?: [0]);
            });
    }
}
