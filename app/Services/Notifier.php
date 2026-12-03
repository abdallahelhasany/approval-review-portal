<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\Notice;

class Notifier
{
    public function send(int $userId, ?ApprovalRequest $request, string $kind, string $message): void
    {
        Notice::create([
            'user_id' => $userId,
            'approval_request_id' => $request?->id,
            'kind' => $kind,
            'message' => $message,
            'created_at' => now(),
        ]);
    }
}
