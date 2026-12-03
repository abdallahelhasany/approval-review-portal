<?php

namespace App\Enums;

enum Decision: string
{
    case Approve = 'approve';
    case Reject = 'reject';
    case RequestChanges = 'request_changes';

    public function requiresComment(): bool
    {
        return $this !== self::Approve;
    }
}
