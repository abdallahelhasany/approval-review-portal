<?php

namespace Tests\Feature;

use App\Enums\Decision;
use App\Enums\RequestStatus;
use App\Models\ApprovalRequest;
use App\Models\Delegation;
use App\Services\DelegationService;
use App\Services\RequestWorkflow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DelegationTest extends TestCase
{
    use RefreshDatabase;

    private RequestWorkflow $flow;

    private DelegationService $delegations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->portal();
        $this->flow = app(RequestWorkflow::class);
        $this->delegations = app(DelegationService::class);
    }

    private function submit(): ApprovalRequest
    {
        return $this->flow->submit($this->u['youssef'], $this->expense, 'Taxi', $this->payload());
    }

    private function delegateSaraToMona(): Delegation
    {
        return $this->delegations->create($this->u['sara'], $this->u['mona'], now()->startOfDay(), now()->addDays(5), 'Leave');
    }

    public function test_the_delegate_can_act_and_the_original_is_blocked(): void
    {
        $r = $this->submit();
        $this->delegateSaraToMona();

        try {
            $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null);
            $this->fail('Sara delegated her approvals and must be blocked.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('delegated', $e->getMessage());
        }
        $this->assertSame(1, $r->fresh()->current_position);

        $r = $this->flow->decide($r, $this->u['mona'], 1, Decision::Approve, 'Covering for Sara');
        $this->assertSame(2, $r->current_position);
    }

    public function test_acting_through_a_delegation_is_visible_in_the_history_and_the_chain(): void
    {
        $r = $this->submit();
        $this->delegateSaraToMona();
        $this->flow->decide($r, $this->u['mona'], 1, Decision::Approve, 'Covering');

        $event = $r->events()->where('action', 'approved')->first();
        $this->assertSame($this->u['mona']->id, $event->actor_id);
        $this->assertSame($this->u['sara']->id, $event->on_behalf_of_id);

        $step = $r->stepsFor()->first();
        $this->assertSame($this->u['mona']->id, $step->acted_by_id);
        $this->assertSame($this->u['sara']->id, $step->on_behalf_of_id);
        $this->assertSame($this->u['sara']->id, $step->approver_id);

        $this->actingAs($this->u['youssef'])->get(route('requests.show', $r))
            ->assertSee('Mona approved step 1')->assertSee('on behalf of Sara');
    }

    public function test_creating_a_delegation_marks_the_history_of_requests_already_waiting(): void
    {
        $r = $this->submit();
        $other = $this->flow->submit($this->u['youssef'], $this->expense, 'Second', $this->payload());
        $this->flow->decide($other, $this->u['sara'], 1, Decision::Approve, null); // now with Omar, not Sara

        $this->delegateSaraToMona();

        $this->assertDatabaseHas('request_events', ['approval_request_id' => $r->id, 'action' => 'delegated', 'on_behalf_of_id' => $this->u['sara']->id]);
        $this->assertDatabaseMissing('request_events', ['approval_request_id' => $other->id, 'action' => 'delegated']);
        $this->actingAs($this->u['youssef'])->get(route('requests.show', $r))
            ->assertSee('Sara delegated their approvals to Mona')->assertSee('covered by Mona');
        $this->assertDatabaseHas('notices', ['user_id' => $this->u['mona']->id, 'kind' => 'delegation']);
    }

    public function test_new_requests_reaching_the_delegator_notify_the_delegate_too(): void
    {
        $this->delegateSaraToMona();
        $r = $this->submit();

        $this->assertDatabaseHas('notices', ['user_id' => $this->u['mona']->id, 'approval_request_id' => $r->id, 'kind' => 'waiting']);
    }

    public function test_inbox_moves_to_the_delegate_and_returns_when_revoked(): void
    {
        $r = $this->submit();

        $this->actingAs($this->u['sara'])->get(route('inbox'))->assertSee('Taxi');
        $this->actingAs($this->u['mona'])->get(route('inbox'))->assertDontSee('Taxi');

        $d = $this->delegateSaraToMona();
        $this->actingAs($this->u['sara'])->get(route('inbox'))->assertDontSee('Taxi');
        $this->actingAs($this->u['mona'])->get(route('inbox'))->assertSee('Taxi')->assertSee('Delegated by Sara');

        $this->actingAs($this->u['sara'])->delete(route('delegations.destroy', $d))->assertRedirect();
        $this->actingAs($this->u['sara'])->get(route('inbox'))->assertSee('Taxi');
        $this->actingAs($this->u['mona'])->get(route('inbox'))->assertDontSee('Taxi');
        $this->assertDatabaseHas('request_events', ['approval_request_id' => $r->id, 'action' => 'delegation_ended']);

        $this->expectException(AuthorizationException::class);
        $this->flow->decide($r, $this->u['mona'], 1, Decision::Approve, null);
    }

    public function test_an_expired_delegation_does_nothing(): void
    {
        $r = $this->submit();
        $this->delegations->create($this->u['sara'], $this->u['mona'], now()->subDays(6), now()->subDays(1), 'Past');

        $this->actingAs($this->u['sara'])->get(route('inbox'))->assertSee('Taxi');
        $this->expectException(AuthorizationException::class);
        $this->flow->decide($r, $this->u['mona'], 1, Decision::Approve, null);
    }

    public function test_a_future_delegation_only_starts_on_its_date(): void
    {
        $r = $this->submit();
        $this->delegations->create($this->u['sara'], $this->u['mona'], now()->addDays(2), now()->addDays(6), 'Trip');

        $this->assertSame(2, $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null)->current_position);

        $this->travelTo(now()->addDays(3));
        $second = $this->flow->submit($this->u['youssef'], $this->expense, 'Later', $this->payload());
        $this->expectException(AuthorizationException::class);
        $this->flow->decide($second, $this->u['sara'], 1, Decision::Approve, null);
    }

    public function test_the_delegate_cannot_decide_their_own_submission(): void
    {
        $this->delegateSaraToMona();
        $r = $this->flow->submit($this->u['mona'], $this->expense, 'Mona expense', $this->payload());

        $this->expectException(AuthorizationException::class);
        $this->flow->decide($r, $this->u['mona'], 1, Decision::Approve, null);
    }

    public function test_overlapping_and_self_delegations_are_refused(): void
    {
        $this->delegateSaraToMona();

        $this->actingAs($this->u['sara'])->post(route('delegations.store'), [
            'delegate_id' => $this->u['omar']->id, 'starts_on' => now()->addDay()->toDateString(), 'ends_on' => now()->addDays(9)->toDateString(),
        ])->assertSessionHasErrors('starts_on');

        $this->actingAs($this->u['omar'])->post(route('delegations.store'), [
            'delegate_id' => $this->u['omar']->id, 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('delegate_id');

        $this->actingAs($this->u['omar'])->post(route('delegations.store'), [
            'delegate_id' => $this->u['layla']->id, 'starts_on' => now()->addDays(3)->toDateString(), 'ends_on' => now()->toDateString(),
        ])->assertSessionHasErrors('ends_on');

        $this->assertSame(1, Delegation::count());
    }

    public function test_only_the_delegator_or_an_admin_can_revoke(): void
    {
        $d = $this->delegateSaraToMona();

        $this->actingAs($this->u['mona'])->delete(route('delegations.destroy', $d))->assertForbidden();
        $this->actingAs($this->u['admin'])->delete(route('delegations.destroy', $d))->assertRedirect();
        $this->assertNotNull($d->fresh()->revoked_at);
    }

    public function test_delegation_form_creates_a_delegation(): void
    {
        $this->actingAs($this->u['sara'])->post(route('delegations.store'), [
            'delegate_id' => $this->u['mona']->id, 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(4)->toDateString(), 'reason' => 'Leave',
        ])->assertRedirect(route('delegations.index'));

        $this->assertSame('Active', Delegation::first()->state());
        $this->actingAs($this->u['sara'])->get(route('delegations.index'))->assertSee('Mona')->assertSee('Active');
    }

    public function test_the_delegate_can_open_a_request_that_waits_on_the_delegator(): void
    {
        $r = $this->submit();
        $this->actingAs($this->u['mona'])->get(route('requests.show', $r))->assertForbidden();

        $this->delegateSaraToMona();
        $this->actingAs($this->u['mona'])->get(route('requests.show', $r))->assertOk()->assertSee('on behalf of Sara');
        $this->assertSame(RequestStatus::Pending, $r->fresh()->status);
    }
}
