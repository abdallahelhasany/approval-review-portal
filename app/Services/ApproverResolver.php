<?php

namespace App\Services;

use App\Models\Delegation;
use App\Models\RequestStep;
use App\Models\User;

/**
 * Works out who may act on a step once delegation is taken into account.
 * While a delegation is active the delegator is blocked and the delegate acts instead.
 */
class ApproverResolver
{
    public function activeDelegationFrom(User|int $delegator): ?Delegation
    {
        return Delegation::query()->active()
            ->where('delegator_id', $delegator instanceof User ? $delegator->id : $delegator)
            ->latest('id')->first();
    }

    public function isDelegatedAway(User|int $user): bool
    {
        return $this->activeDelegationFrom($user) !== null;
    }

    /** Approver ids whose pending items this user may act on right now. */
    public function actingIds(User $user): array
    {
        $ids = [];
        if (! $this->isDelegatedAway($user)) {
            $ids[] = $user->id;
        }
        $delegators = Delegation::query()->active()->where('delegate_id', $user->id)->pluck('delegator_id');

        return array_values(array_unique(array_merge($ids, $delegators->all())));
    }

    /**
     * @return array{allowed: bool, on_behalf_of: ?int, reason: ?string}
     */
    public function authority(User $user, RequestStep $step): array
    {
        $approverId = $step->approver_id;
        $delegation = $this->activeDelegationFrom($approverId);

        if ($delegation !== null) {
            if ($delegation->delegate_id === $user->id) {
                return ['allowed' => true, 'on_behalf_of' => $approverId, 'reason' => null];
            }

            return [
                'allowed' => false,
                'on_behalf_of' => null,
                'reason' => $user->id === $approverId
                    ? 'You have delegated your approvals until '.$delegation->ends_on->format('j M Y').'.'
                    : 'This step is not assigned to you.',
            ];
        }

        if ($user->id === $approverId) {
            return ['allowed' => true, 'on_behalf_of' => null, 'reason' => null];
        }

        return ['allowed' => false, 'on_behalf_of' => null, 'reason' => 'This step is not assigned to you.'];
    }
}
