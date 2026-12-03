<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\Delegation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DelegationService
{
    public function __construct(
        private readonly RequestWorkflow $workflow,
        private readonly Notifier $notifier,
    ) {
    }

    public function create(User $delegator, User $delegate, CarbonInterface $startsOn, CarbonInterface $endsOn, ?string $reason): Delegation
    {
        if ($delegator->id === $delegate->id) {
            throw ValidationException::withMessages(['delegate_id' => 'You cannot delegate to yourself.']);
        }
        if ($endsOn->lt($startsOn)) {
            throw ValidationException::withMessages(['ends_on' => 'The end date must be on or after the start date.']);
        }

        return DB::transaction(function () use ($delegator, $delegate, $startsOn, $endsOn, $reason) {
            $overlap = Delegation::query()
                ->where('delegator_id', $delegator->id)
                ->whereNull('revoked_at')
                ->whereDate('starts_on', '<=', $endsOn->toDateString())
                ->whereDate('ends_on', '>=', $startsOn->toDateString())
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['starts_on' => 'You already have a delegation covering part of these dates. Revoke it first.']);
            }

            $delegation = Delegation::create([
                'delegator_id' => $delegator->id,
                'delegate_id' => $delegate->id,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'reason' => $reason,
            ]);

            $this->notifier->send($delegate->id, null, 'delegation', $delegator->name.' delegated their approvals to you from '.$startsOn->format('j M').' to '.$endsOn->format('j M Y').'.');

            if ($delegation->isActive()) {
                $this->recordOnWaitingRequests($delegation, 'delegated');
            }

            return $delegation;
        });
    }

    public function revoke(Delegation $delegation, User $by): Delegation
    {
        if ($delegation->revoked_at !== null) {
            return $delegation;
        }

        return DB::transaction(function () use ($delegation, $by) {
            $wasActive = $delegation->isActive();
            $delegation->update(['revoked_at' => now()]);
            if ($wasActive) {
                $this->recordOnWaitingRequests($delegation, 'delegation_ended', $by);
            }
            $this->notifier->send($delegation->delegate_id, null, 'delegation', $delegation->delegator->name.' ended the delegation to you.');

            return $delegation;
        });
    }

    /** Puts a line in the history of every request currently waiting on the delegator. */
    private function recordOnWaitingRequests(Delegation $delegation, string $action, ?User $by = null): void
    {
        ApprovalRequest::query()->waitingOn([$delegation->delegator_id])->get()->each(function (ApprovalRequest $request) use ($delegation, $action, $by) {
            $this->workflow->log(
                $request,
                $by ?? $delegation->delegator,
                $action,
                $request->current_position,
                $delegation->delegator_id,
                $delegation->reason,
                ['delegate' => $delegation->delegate->name, 'ends_on' => $delegation->ends_on->toDateString()],
            );
        });
    }
}
