<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Models\ApprovalRequest;

class OverdueFlagger
{
    public function __construct(
        private readonly RequestWorkflow $workflow,
        private readonly ApproverResolver $resolver,
        private readonly Notifier $notifier,
    ) {
    }

    /** Flags requests that waited longer than their type allows. Safe to run repeatedly. */
    public function run(): int
    {
        $flagged = 0;

        ApprovalRequest::query()
            ->with(['type'])
            ->where('status', RequestStatus::Pending->value)
            ->whereNull('overdue_flagged_at')
            ->whereNotNull('waiting_since')
            ->get()
            ->each(function (ApprovalRequest $request) use (&$flagged) {
                if (! $request->isOverdue()) {
                    return;
                }
                $step = $request->currentStep();
                $request->update(['overdue_flagged_at' => now()]);
                $hours = (int) $request->waiting_since->diffInHours(now());
                $this->workflow->log($request, null, 'flagged_overdue', $step->position, null, null, ['waiting_hours' => $hours, 'sla_hours' => $request->type->sla_hours]);

                $message = $request->reference.' "'.$request->title.'" has waited '.$hours.' hours at "'.$step->name.'".';
                $this->notifier->send($step->approver_id, $request, 'overdue', $message);
                $delegation = $this->resolver->activeDelegationFrom($step->approver_id);
                if ($delegation !== null) {
                    $this->notifier->send($delegation->delegate_id, $request, 'overdue', $message);
                }
                $flagged++;
            });

        return $flagged;
    }
}
