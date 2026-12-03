<?php

namespace Tests\Feature;

use App\Enums\Decision;
use App\Models\ApprovalRequest;
use App\Services\DelegationService;
use App\Services\OverdueFlagger;
use App\Services\RequestWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OverdueTest extends TestCase
{
    use RefreshDatabase;

    private RequestWorkflow $flow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->portal();
        $this->flow = app(RequestWorkflow::class);
    }

    private function submit(): ApprovalRequest
    {
        return $this->flow->submit($this->u['youssef'], $this->expense, 'Taxi', $this->payload());
    }

    public function test_nothing_is_flagged_inside_the_limit_and_it_is_flagged_after(): void
    {
        $r = $this->submit();

        $this->travelTo(now()->addHours(47));
        $this->artisan('approvals:flag-overdue')->expectsOutput('0 request(s) flagged.')->assertSuccessful();
        $this->assertNull($r->fresh()->overdue_flagged_at);
        $this->assertFalse($r->fresh()->isOverdue());

        $this->travelTo(now()->addHours(2));
        $this->artisan('approvals:flag-overdue')->expectsOutput('1 request(s) flagged.')->assertSuccessful();
        $this->assertNotNull($r->fresh()->overdue_flagged_at);
        $this->assertTrue($r->fresh()->isOverdue());
    }

    public function test_flagging_reminds_the_approver_logs_it_and_runs_only_once(): void
    {
        $r = $this->submit();
        $this->travelTo(now()->addHours(50));

        $this->assertSame(1, app(OverdueFlagger::class)->run());
        $this->assertSame(0, app(OverdueFlagger::class)->run());

        $this->assertDatabaseHas('notices', ['user_id' => $this->u['sara']->id, 'kind' => 'overdue']);
        $this->assertSame(1, $r->events()->where('action', 'flagged_overdue')->count());
        $this->assertSame(1, \App\Models\Notice::where('kind', 'overdue')->count());
        $this->assertSame(50, $r->events()->where('action', 'flagged_overdue')->first()->meta['waiting_hours']);
    }

    public function test_the_clock_restarts_at_each_step_and_the_flag_clears_on_progress(): void
    {
        $r = $this->submit();
        $this->travelTo(now()->addHours(50));
        app(OverdueFlagger::class)->run();

        $r = $this->flow->decide($r, $this->u['sara'], 1, Decision::Approve, null);
        $this->assertNull($r->overdue_flagged_at);
        $this->assertFalse($r->isOverdue());

        $this->travelTo(now()->addHours(30));
        $this->assertSame(0, app(OverdueFlagger::class)->run());
        $this->travelTo(now()->addHours(30));
        $this->assertSame(1, app(OverdueFlagger::class)->run());
        $this->assertSame($this->u['omar']->id, \App\Models\Notice::where('kind', 'overdue')->latest('id')->first()->user_id);
    }

    public function test_closed_requests_are_never_flagged(): void
    {
        $r = $this->submit();
        $this->flow->decide($r, $this->u['sara'], 1, Decision::Reject, 'No');
        $w = $this->submit();
        $this->flow->withdraw($w, $this->u['youssef']);

        $this->travelTo(now()->addDays(10));
        $this->assertSame(0, app(OverdueFlagger::class)->run());
    }

    public function test_the_limit_comes_from_the_request_type(): void
    {
        $this->expense->update(['sla_hours' => 4]);
        $r = $this->submit();

        $this->travelTo(now()->addHours(5));
        $this->assertSame(1, app(OverdueFlagger::class)->run());
        $this->assertNotNull($r->fresh()->overdue_flagged_at);
    }

    public function test_the_delegate_is_reminded_too(): void
    {
        app(DelegationService::class)->create($this->u['sara'], $this->u['mona'], now()->startOfDay(), now()->addDays(10), null);
        $this->submit();
        $this->travelTo(now()->addHours(60));
        app(OverdueFlagger::class)->run();

        $this->assertDatabaseHas('notices', ['user_id' => $this->u['mona']->id, 'kind' => 'overdue']);
    }

    public function test_flagged_requests_show_in_lists_and_can_be_filtered(): void
    {
        $old = $this->submit();
        $this->travelTo(now()->addHours(60));
        $fresh = $this->flow->submit($this->u['youssef'], $this->expense, 'Fresh one', $this->payload());
        app(OverdueFlagger::class)->run();

        $this->actingAs($this->u['youssef'])->get(route('requests.index', ['flag' => 'overdue']))
            ->assertSee('Taxi')->assertDontSee('Fresh one')->assertSee('Waiting too long');
        $this->actingAs($this->u['sara'])->get(route('inbox'))->assertSee('Too long');
        $this->actingAs($this->u['admin'])->get(route('dashboard'))->assertSee('Stalled across the portal');
        $this->assertNotNull($fresh);
        $this->assertNotNull($old);
    }

    public function test_the_command_is_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('approvals:flag-overdue')->assertSuccessful();
    }
}
