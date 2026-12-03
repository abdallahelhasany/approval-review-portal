<?php

namespace App\Console\Commands;

use App\Services\OverdueFlagger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('approvals:flag-overdue')]
#[Description('Flag requests that have waited too long at their current step and remind the approver')]
class FlagOverdueRequests extends Command
{
    public function handle(OverdueFlagger $flagger): int
    {
        $count = $flagger->run();
        $this->info($count.' request(s) flagged.');

        return self::SUCCESS;
    }
}
