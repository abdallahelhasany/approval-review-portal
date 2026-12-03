<?php

namespace App\Policies;

use App\Enums\RequestStatus;
use App\Models\ApprovalRequest;
use App\Models\Delegation;
use App\Models\User;

class ApprovalRequestPolicy
{
    public function view(User $user, ApprovalRequest $request): bool
    {
        if ($user->isAdmin() || $request->submitter_id === $user->id) {
            return true;
        }

        $approverIds = $request->steps()->distinct()->pluck('approver_id');
        if ($approverIds->contains($user->id)) {
            return true;
        }

        return Delegation::query()->where('delegate_id', $user->id)->whereIn('delegator_id', $approverIds)->exists();
    }

    public function revise(User $user, ApprovalRequest $request): bool
    {
        return $request->submitter_id === $user->id
            && in_array($request->status, [RequestStatus::ChangesRequested, RequestStatus::Rejected], true);
    }

    public function withdraw(User $user, ApprovalRequest $request): bool
    {
        return $request->submitter_id === $user->id && $request->status->isOpen();
    }
}
