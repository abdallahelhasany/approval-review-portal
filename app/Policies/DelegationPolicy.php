<?php

namespace App\Policies;

use App\Models\Delegation;
use App\Models\User;

class DelegationPolicy
{
    public function revoke(User $user, Delegation $delegation): bool
    {
        return $delegation->delegator_id === $user->id || $user->isAdmin();
    }
}
