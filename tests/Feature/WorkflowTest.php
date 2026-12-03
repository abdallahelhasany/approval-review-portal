<?php

namespace Tests\Feature;

use App\Enums\Decision;
use App\Enums\RequestStatus;
use App\Enums\StepStatus;
use App\Models\ApprovalRequest;
use App\Services\RequestWorkflow;
use App\Services\WorkflowException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private RequestWorkflow $flow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->portal();
        $this->flow = app(RequestWorkflow::class);
    }

    private function submit(array $data = []): ApprovalRequest
    {
        return $this->flow->submit($this->u['youssef'], $this->expense, 'Client lunch', $this->payload($data));
    }

    public function test_submitting_creates_version_one_a_step_snapshot_and_notifies_the_first_approver(): void
    {
        $r = $this->submit();

        $this->assertSame('EXP-'.str_pad((string) $r->id, 4, '0', STR_PAD_LEFT), $r->reference);
        $this->assertSame(RequestStatus::Pending, $r->status);
        $this->assertSame(1, $r->current_position);
        $this->assertCount(1, $r->versions);
        $this->assertSame([1, 2, 3], $r->stepsFor()->pluck('position')->all());
        $this->assertDatabaseHas('notices', ['user_id' => $this->u['sara']->id, 'kind' => 'waiting', 'approval_request_id' => $r->id]);
        $this->assertDatabaseMissing('notices', ['user_id' => $this->u['omar']->id]);
    }

    public function test_chain_advances_one_step_at_a_time_in_order(): void
    {
        $r = $this->submit();

        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null);
        $this->assertSame(2, $r->current_position);
        $this->assertSame(RequestStatus::Pending, $r->status);
        $this->assertDatabaseHas('notices', ['user_id' => $this->u['omar']->id, 'kind' => 'waiting']);

        $r = $this->flow->decide($r, $this->u['omar'], 2, Decision::Approve, 'ok');
        $this->assertSame(3, $r->current_position);

        $r = $this->flow->decide($r, $this->u['layla'], 3, Decision::Approve, null);
        $this->assertSame(RequestStatus::Approved, $r->status);
        $this->assertNull($r->current_position);
        $this->assertNotNull($r->completed_at);
        $this->assertDatabaseHas('notices', ['user_id' => $this->u['youssef']->id, 'kind' => 'approved']);
    }

    public function test_out_of_order_approval_is_refused_and_changes_nothing(): void
    {
        $r = $this->submit();

        try {
            $this->flow->decide($r, $this->u['layla'], 3, Decision::Approve, null);
            $this->fail('Approving step 3 first should be refused.');
        } catch (WorkflowException $e) {
            $this->assertStringContainsString('in order', $e->getMessage());
        }

        $r->refresh();
        $this->assertSame(1, $r->current_position);
        $this->assertSame(StepStatus::Pending, $r->stepsFor()->last()->status);
        $this->assertDatabaseMissing('request_events', ['approval_request_id' => $r->id, 'action' => 'approved']);
    }

    public function test_out_of_order_approval_over_http_is_refused(): void
    {
        $r = $this->submit();

        $this->actingAs($this->u['omar'])
            ->post(route('requests.decide', [$r, 2]), ['decision' => 'approve'])
            ->assertSessionHasErrors('decision');

        $this->assertSame(1, $r->fresh()->current_position);
    }

    public function test_someone_who_is_not_the_current_approver_cannot_decide(): void
    {
        $r = $this->submit();

        $this->expectException(AuthorizationException::class);
        $this->flow->decide($r, $this->u['omar'], 1, Decision::Approve, null);
    }

    public function test_a_stranger_gets_403_over_http(): void
    {
        $r = $this->submit();

        $this->actingAs($this->u['mona'])
            ->post(route('requests.decide', [$r, 1]), ['decision' => 'approve'])
            ->assertForbidden();
        $this->assertSame(RequestStatus::Pending, $r->fresh()->status);
    }

    public function test_submitter_cannot_approve_their_own_request(): void
    {
        $this->expense->steps()->where('position', 1)->update(['approver_id' => $this->u['youssef']->id]);
        $r = $this->submit();

        $this->expectException(AuthorizationException::class);
        $this->flow->decide($r, $this->u['youssef'], 1, Decision::Approve, null);
    }

    public function test_a_decision_cannot_be_taken_twice(): void
    {
        $r = $this->submit();
        $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null);

        $this->expectException(WorkflowException::class);
        $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null);
    }

    public function test_rejecting_requires_a_comment(): void
    {
        $r = $this->submit();

        $this->expectException(ValidationException::class);
        $this->flow->decide($r, $this->u['sara'], 1, Decision::Reject, '  ');
    }

    public function test_reject_over_http_without_comment_shows_a_validation_error(): void
    {
        $r = $this->submit();

        $this->actingAs($this->u['sara'])
            ->post(route('requests.decide', [$r, 1]), ['decision' => 'reject'])
            ->assertSessionHasErrors('comment');
        $this->assertSame(RequestStatus::Pending, $r->fresh()->status);
    }

    public function test_reject_sends_it_back_to_the_submitter_and_stops_the_chain(): void
    {
        $r = $this->submit();
        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null);
        $r = $this->flow->decide($r, $this->u['omar'], 2, Decision::Reject, 'Over budget');

        $this->assertSame(RequestStatus::Rejected, $r->status);
        $this->assertNull($r->current_position);
        $this->assertDatabaseHas('notices', ['user_id' => $this->u['youssef']->id, 'kind' => 'rejected']);

        $this->expectException(WorkflowException::class);
        $this->flow->decide($r, $this->u['layla'], 3, Decision::Approve, null);
    }

    public function test_changes_requested_then_resubmit_bumps_version_and_resumes_at_the_asking_step(): void
    {
        $r = $this->submit(['amount' => 900]);
        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, 'fine');
        $r = $this->flow->decide($r, $this->u['omar'], 2, Decision::RequestChanges, 'Amount looks high, attach the split');
        $this->assertSame(RequestStatus::ChangesRequested, $r->status);

        $r = $this->flow->resubmit($r, $this->u['youssef'], 'Client lunch', $this->payload(['amount' => 650]), 'Corrected the amount');

        $this->assertSame(2, $r->current_version);
        $this->assertSame(RequestStatus::Pending, $r->status);
        $this->assertSame(2, $r->current_position);
        $steps = $r->stepsFor(2)->keyBy('position');
        $this->assertSame(StepStatus::Carried, $steps[1]->status);
        $this->assertSame($this->u['sara']->id, $steps[1]->acted_by_id);
        $this->assertSame(StepStatus::Pending, $steps[2]->status);
        $this->assertSame(StepStatus::Pending, $steps[3]->status);

        // Version 1 is kept untouched and its steps keep the decision that was taken.
        $this->assertEquals(900, $r->version(1)->data['amount']);
        $this->assertSame(StepStatus::ChangesRequested, $r->stepsFor(1)->firstWhere('position', 2)->status);
        $this->assertSame('Corrected the amount', $r->version(2)->note);
        $this->assertSame('Amount', $r->version(2)->changes[0]['label']);
        $this->assertSame('900', $r->version(2)->changes[0]['old']);
        $this->assertSame('650', $r->version(2)->changes[0]['new']);
        $this->assertDatabaseHas('notices', ['user_id' => $this->u['omar']->id, 'approval_request_id' => $r->id, 'kind' => 'waiting']);

        // Step 1 is not asked again: Sara has nothing to approve, Omar does.
        $r = $this->flow->decide($r, $this->u['omar'], 2, Decision::Approve, null);
        $this->assertSame(3, $r->current_position);
    }

    public function test_rejection_then_resubmit_restarts_the_whole_chain(): void
    {
        $r = $this->submit();
        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null);
        $r = $this->flow->decide($r, $this->u['omar'], 2, Decision::Reject, 'No receipts');

        $r = $this->flow->resubmit($r, $this->u['youssef'], 'Client lunch (receipts attached)', $this->payload(), null);

        $this->assertSame(2, $r->current_version);
        $this->assertSame(1, $r->current_position);
        $this->assertSame([StepStatus::Pending], $r->stepsFor(2)->pluck('status')->unique()->all());
        $this->assertSame('Client lunch (receipts attached)', $r->title);
    }

    public function test_resubmitting_without_any_change_is_refused(): void
    {
        $r = $this->submit();
        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::RequestChanges, 'Add detail');

        try {
            $this->flow->resubmit($r, $this->u['youssef'], 'Client lunch', $this->payload(), null);
            $this->fail('An unchanged resubmission should be refused.');
        } catch (ValidationException) {
            $this->assertSame(1, $r->fresh()->current_version);
            $this->assertSame(RequestStatus::ChangesRequested, $r->fresh()->status);
        }
    }

    public function test_only_the_submitter_can_revise_and_only_after_it_was_sent_back(): void
    {
        $r = $this->submit();

        $this->actingAs($this->u['youssef'])->get(route('requests.edit', $r))->assertForbidden();

        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::RequestChanges, 'More detail');
        $this->actingAs($this->u['sara'])->get(route('requests.edit', $r))->assertForbidden();
        $this->actingAs($this->u['youssef'])->get(route('requests.edit', $r))->assertOk()->assertSee('More detail');
    }

    public function test_revising_over_http_validates_and_creates_the_new_version(): void
    {
        $r = $this->submit();
        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::RequestChanges, 'More detail');

        $this->actingAs($this->u['youssef'])
            ->put(route('requests.update', $r), ['title' => 'Client lunch', 'data' => ['amount' => '', 'reason' => 'x']])
            ->assertSessionHasErrors('data.amount');

        $this->actingAs($this->u['youssef'])
            ->put(route('requests.update', $r), ['title' => 'Client lunch', 'note' => 'Added detail', 'data' => $this->payload(['reason' => 'Lunch with two clients from Delta'])])
            ->assertRedirect(route('requests.show', $r));

        $this->assertSame(2, $r->fresh()->current_version);
        $this->assertSame('Lunch with two clients from Delta', $r->fresh()->version(2)->data['reason']);
    }

    public function test_history_records_every_action_in_order(): void
    {
        $r = $this->submit();
        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, 'ok');
        $r = $this->flow->decide($r, $this->u['omar'], 2, Decision::RequestChanges, 'Receipts please');
        $r = $this->flow->resubmit($r, $this->u['youssef'], 'Client lunch', $this->payload(['amount' => 480]), 'Receipts in the folder');
        $r = $this->flow->decide($r, $this->u['omar'], 2, Decision::Reject, 'Policy');

        $events = $r->events()->get();
        $this->assertSame(['submitted', 'approved', 'changes_requested', 'resubmitted', 'rejected'], $events->pluck('action')->all());
        $this->assertSame([$this->u['youssef']->id, $this->u['sara']->id, $this->u['omar']->id, $this->u['youssef']->id, $this->u['omar']->id], $events->pluck('actor_id')->all());
        $this->assertSame('Receipts please', $events[2]->comment);
        $this->assertSame([1, 1, 1, 2, 2], $events->pluck('version')->all());

        $this->actingAs($this->u['youssef'])->get(route('requests.show', $r))
            ->assertOk()->assertSee('Receipts please')->assertSee('Policy')->assertSee('Sara approved step 1');
    }

    public function test_withdraw_closes_the_request(): void
    {
        $r = $this->submit();

        $this->actingAs($this->u['sara'])->post(route('requests.withdraw', $r))->assertForbidden();
        $this->actingAs($this->u['youssef'])->post(route('requests.withdraw', $r))->assertRedirect();

        $r->refresh();
        $this->assertSame(RequestStatus::Withdrawn, $r->status);
        $this->assertNull($r->current_position);
        $this->expectException(WorkflowException::class);
        $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null);
    }

    public function test_two_requests_walk_the_same_chain_independently(): void
    {
        $a = $this->submit();
        $b = $this->submit(['amount' => 70]);

        $this->flow->decide($a, $this->u['sara'], 1, Decision::Approve, null);

        $this->assertSame(2, $a->fresh()->current_position);
        $this->assertSame(1, $b->fresh()->current_position);
    }

    public function test_a_type_without_steps_cannot_receive_requests(): void
    {
        $this->expense->steps()->delete();

        $this->expectException(WorkflowException::class);
        $this->submit();
    }

    public function test_editing_the_chain_does_not_change_requests_already_in_review(): void
    {
        $r = $this->submit();
        $this->actingAs($this->u['admin'])->put(route('types.update', $this->expense), [
            'sla_hours' => 24,
            'steps' => [['name' => 'Single sign-off', 'approver_id' => $this->u['layla']->id]],
        ])->assertRedirect(route('types.index'));

        $this->assertCount(3, $r->fresh()->stepsFor());
        $new = $this->submit();
        $this->assertCount(1, $new->stepsFor());
        $this->assertSame($this->u['layla']->id, $new->currentStep()->approver_id);
    }
}
