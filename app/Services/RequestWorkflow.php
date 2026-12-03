<?php

namespace App\Services;

use App\Enums\Decision;
use App\Enums\RequestStatus;
use App\Enums\StepStatus;
use App\Models\ApprovalRequest;
use App\Models\RequestEvent;
use App\Models\RequestStep;
use App\Models\RequestType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestWorkflow
{
    public function __construct(
        private readonly ApproverResolver $resolver,
        private readonly VersionDiffer $differ,
        private readonly Notifier $notifier,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function submit(User $submitter, RequestType $type, string $title, array $data): ApprovalRequest
    {
        return DB::transaction(function () use ($submitter, $type, $title, $data) {
            $chain = $type->steps()->get();
            if ($chain->isEmpty()) {
                throw new WorkflowException('This request type has no approval steps yet.');
            }

            $request = ApprovalRequest::create([
                'request_type_id' => $type->id,
                'submitter_id' => $submitter->id,
                'title' => $title,
                'status' => RequestStatus::Pending,
                'current_version' => 1,
                'current_position' => $chain->first()->position,
                'waiting_since' => now(),
                'submitted_at' => now(),
            ]);
            $request->update(['reference' => $type->prefix.'-'.str_pad((string) $request->id, 4, '0', STR_PAD_LEFT)]);

            $request->versions()->create([
                'number' => 1,
                'title' => $title,
                'data' => $data,
                'created_by' => $submitter->id,
                'created_at' => now(),
            ]);

            foreach ($chain as $step) {
                $request->steps()->create([
                    'version' => 1,
                    'position' => $step->position,
                    'name' => $step->name,
                    'approver_id' => $step->approver_id,
                    'status' => StepStatus::Pending,
                ]);
            }

            $this->log($request, $submitter, 'submitted', comment: null);
            $this->notifyApprover($request, $request->currentStep());

            return $request->fresh();
        });
    }

    public function decide(ApprovalRequest $request, User $actor, int $position, Decision $decision, ?string $comment): ApprovalRequest
    {
        $comment = $comment !== null ? trim($comment) : null;
        if ($decision->requiresComment() && ($comment === null || $comment === '')) {
            throw ValidationException::withMessages(['comment' => 'A comment is required when you reject or ask for changes.']);
        }

        return DB::transaction(function () use ($request, $actor, $position, $decision, $comment) {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($locked->status !== RequestStatus::Pending) {
                throw new WorkflowException('This request is not waiting for a decision ('.strtolower($locked->status->label()).').');
            }
            if ($locked->current_position !== $position) {
                throw new WorkflowException('Step '.$position.' is not the current step. Approvals follow the chain in order.');
            }
            if ($actor->id === $locked->submitter_id) {
                throw new AuthorizationException('You cannot decide on your own request.');
            }

            $step = $locked->currentStep();
            $authority = $this->resolver->authority($actor, $step);
            if (! $authority['allowed']) {
                throw new AuthorizationException($authority['reason'] ?? 'This step is not assigned to you.');
            }

            $step->update([
                'status' => match ($decision) {
                    Decision::Approve => StepStatus::Approved,
                    Decision::Reject => StepStatus::Rejected,
                    Decision::RequestChanges => StepStatus::ChangesRequested,
                },
                'acted_by_id' => $actor->id,
                'on_behalf_of_id' => $authority['on_behalf_of'],
                'acted_at' => now(),
                'comment' => $comment,
            ]);

            $this->log($locked, $actor, match ($decision) {
                Decision::Approve => 'approved',
                Decision::Reject => 'rejected',
                Decision::RequestChanges => 'changes_requested',
            }, $position, $authority['on_behalf_of'], $comment, ['step' => $step->name]);

            match ($decision) {
                Decision::Approve => $this->advance($locked, $step),
                Decision::Reject => $this->closeForSubmitter($locked, RequestStatus::Rejected, $step, $actor, $comment),
                Decision::RequestChanges => $this->closeForSubmitter($locked, RequestStatus::ChangesRequested, $step, $actor, $comment),
            };

            return $locked->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function resubmit(ApprovalRequest $request, User $actor, string $title, array $data, ?string $note): ApprovalRequest
    {
        return DB::transaction(function () use ($request, $actor, $title, $data, $note) {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($locked->submitter_id !== $actor->id) {
                throw new AuthorizationException('Only the submitter can revise this request.');
            }
            if (! in_array($locked->status, [RequestStatus::ChangesRequested, RequestStatus::Rejected], true)) {
                throw new WorkflowException('Only a request that was sent back can be revised.');
            }

            $previous = $locked->version();
            $changes = $this->differ->diff($locked->type, $previous->title, $previous->data, $title, $data);
            if ($changes === []) {
                throw ValidationException::withMessages(['title' => 'Nothing changed since the last version. Edit the request before resubmitting.']);
            }

            $previousSteps = $locked->stepsFor($locked->current_version);
            // A rejection restarts the whole chain; a change request resumes at the step that asked for it.
            $asked = $previousSteps->firstWhere('status', StepStatus::ChangesRequested);
            $restartAt = $locked->status === RequestStatus::ChangesRequested && $asked ? $asked->position : $previousSteps->first()->position;

            $next = $locked->current_version + 1;
            $locked->versions()->create([
                'number' => $next,
                'title' => $title,
                'data' => $data,
                'note' => $note,
                'changes' => $changes,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            foreach ($previousSteps as $old) {
                $carried = $old->position < $restartAt && in_array($old->status, [StepStatus::Approved, StepStatus::Carried], true);
                $locked->steps()->create([
                    'version' => $next,
                    'position' => $old->position,
                    'name' => $old->name,
                    'approver_id' => $old->approver_id,
                    'status' => $carried ? StepStatus::Carried : StepStatus::Pending,
                    'acted_by_id' => $carried ? $old->acted_by_id : null,
                    'on_behalf_of_id' => $carried ? $old->on_behalf_of_id : null,
                    'acted_at' => $carried ? $old->acted_at : null,
                    'comment' => $carried ? $old->comment : null,
                ]);
            }

            $locked->update([
                'title' => $title,
                'status' => RequestStatus::Pending,
                'current_version' => $next,
                'current_position' => $restartAt,
                'waiting_since' => now(),
                'overdue_flagged_at' => null,
                'completed_at' => null,
            ]);

            $this->log($locked, $actor, 'resubmitted', $restartAt, null, $note, [
                'restart_position' => $restartAt,
                'changed' => array_column($changes, 'label'),
            ]);
            $this->notifyApprover($locked, $locked->currentStep());

            return $locked->fresh();
        });
    }

    public function withdraw(ApprovalRequest $request, User $actor): ApprovalRequest
    {
        return DB::transaction(function () use ($request, $actor) {
            $locked = ApprovalRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($locked->submitter_id !== $actor->id) {
                throw new AuthorizationException('Only the submitter can withdraw this request.');
            }
            if (! $locked->status->isOpen()) {
                throw new WorkflowException('This request is already closed.');
            }
            $locked->update([
                'status' => RequestStatus::Withdrawn,
                'current_position' => null,
                'waiting_since' => null,
                'overdue_flagged_at' => null,
                'completed_at' => now(),
            ]);
            $this->log($locked, $actor, 'withdrawn');

            return $locked->fresh();
        });
    }

    private function advance(ApprovalRequest $request, RequestStep $done): void
    {
        $next = $request->steps()
            ->where('version', $request->current_version)
            ->where('position', '>', $done->position)
            ->where('status', StepStatus::Pending->value)
            ->orderBy('position')->first();

        if ($next === null) {
            $request->update([
                'status' => RequestStatus::Approved,
                'current_position' => null,
                'waiting_since' => null,
                'overdue_flagged_at' => null,
                'completed_at' => now(),
            ]);
            $this->notifier->send($request->submitter_id, $request, 'approved', $request->reference.' was approved at every step.');

            return;
        }

        $request->update([
            'current_position' => $next->position,
            'waiting_since' => now(),
            'overdue_flagged_at' => null,
        ]);
        $this->notifyApprover($request, $next);
    }

    private function closeForSubmitter(ApprovalRequest $request, RequestStatus $status, RequestStep $step, User $actor, ?string $comment): void
    {
        $request->update([
            'status' => $status,
            'current_position' => null,
            'waiting_since' => null,
            'overdue_flagged_at' => null,
            'completed_at' => $status === RequestStatus::Rejected ? now() : null,
        ]);
        $verb = $status === RequestStatus::Rejected ? 'rejected' : 'sent back for changes';
        $this->notifier->send(
            $request->submitter_id,
            $request,
            $status->value,
            $request->reference.' was '.$verb.' at "'.$step->name.'" by '.$actor->name.'.',
        );
    }

    private function notifyApprover(ApprovalRequest $request, RequestStep $step): void
    {
        $message = $request->reference.' "'.$request->title.'" is waiting for you at "'.$step->name.'".';
        $this->notifier->send($step->approver_id, $request, 'waiting', $message);

        $delegation = $this->resolver->activeDelegationFrom($step->approver_id);
        if ($delegation !== null) {
            $this->notifier->send($delegation->delegate_id, $request, 'waiting', $message.' It was delegated to you by '.$delegation->delegator->name.'.');
        }
    }

    public function log(ApprovalRequest $request, ?User $actor, string $action, ?int $position = null, ?int $onBehalfOf = null, ?string $comment = null, ?array $meta = null): RequestEvent
    {
        return RequestEvent::create([
            'approval_request_id' => $request->id,
            'version' => $request->current_version,
            'actor_id' => $actor?->id,
            'action' => $action,
            'step_position' => $position,
            'on_behalf_of_id' => $onBehalfOf,
            'comment' => $comment,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
