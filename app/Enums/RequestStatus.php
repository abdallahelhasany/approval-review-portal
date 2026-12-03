<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Pending = 'pending';
    case ChangesRequested = 'changes_requested';
    case Rejected = 'rejected';
    case Approved = 'approved';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'In review',
            self::ChangesRequested => 'Changes requested',
            self::Rejected => 'Rejected',
            self::Approved => 'Approved',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'brand',
            self::ChangesRequested => 'warn',
            self::Rejected => 'danger',
            self::Approved => 'ok',
            self::Withdrawn => 'muted',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::ChangesRequested], true);
    }
}
