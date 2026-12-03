<?php

namespace App\Enums;

enum StepStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Carried = 'carried';
    case Rejected = 'rejected';
    case ChangesRequested = 'changes_requested';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting',
            self::Approved => 'Approved',
            self::Carried => 'Approved earlier',
            self::Rejected => 'Rejected',
            self::ChangesRequested => 'Changes requested',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'muted',
            self::Approved, self::Carried => 'ok',
            self::Rejected => 'danger',
            self::ChangesRequested => 'warn',
        };
    }
}
