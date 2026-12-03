<?php

namespace Tests\Feature;

use App\Enums\Decision;
use App\Models\ApprovalRequest;
use App\Models\RequestType;
use App\Services\RequestWorkflow;
use App\Services\VersionDiffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->portal();
    }

    public function test_creating_a_request_over_http_validates_the_type_fields(): void
    {
        $this->actingAs($this->u['youssef'])
            ->post(route('requests.store', $this->expense), ['title' => '', 'data' => ['amount' => 'abc']])
            ->assertSessionHasErrors(['title', 'data.amount', 'data.reason']);
        $this->assertSame(0, ApprovalRequest::count());

        $this->actingAs($this->u['youssef'])
            ->post(route('requests.store', $this->expense), ['title' => 'Taxi', 'data' => $this->payload(['extra' => 'ignored'])])
            ->assertRedirect();

        $r = ApprovalRequest::first();
        $this->assertSame(['amount', 'reason'], array_keys($r->version()->data));
        $this->assertSame($this->u['youssef']->id, $r->submitter_id);
    }

    public function test_select_and_date_rules_come_from_the_type_definition(): void
    {
        $leave = RequestType::create(['key' => 'leave', 'name' => 'Leave', 'prefix' => 'LEV', 'sla_hours' => 72, 'fields' => [
            ['key' => 'from', 'label' => 'First day', 'type' => 'date', 'required' => true],
            ['key' => 'to', 'label' => 'Last day', 'type' => 'date', 'required' => true, 'after_or_equal' => 'from'],
            ['key' => 'kind', 'label' => 'Kind', 'type' => 'select', 'required' => true, 'options' => ['Annual', 'Sick']],
        ]]);
        $leave->steps()->create(['position' => 1, 'name' => 'Manager', 'approver_id' => $this->u['sara']->id]);

        $this->actingAs($this->u['youssef'])->post(route('requests.store', $leave), [
            'title' => 'Leave', 'data' => ['from' => '2026-12-10', 'to' => '2026-12-08', 'kind' => 'Holiday'],
        ])->assertSessionHasErrors(['data.to', 'data.kind']);

        $this->actingAs($this->u['youssef'])->post(route('requests.store', $leave), [
            'title' => 'Leave', 'data' => ['from' => '2026-12-10', 'to' => '2026-12-12', 'kind' => 'Annual'],
        ])->assertSessionDoesntHaveErrors();
    }

    public function test_only_people_involved_can_open_a_request_and_admins_can(): void
    {
        $r = app(RequestWorkflow::class)->submit($this->u['youssef'], $this->expense, 'Taxi', $this->payload());

        foreach (['youssef', 'sara', 'omar', 'layla', 'admin'] as $who) {
            $this->actingAs($this->u[$who])->get(route('requests.show', $r))->assertOk();
        }
        $this->actingAs($this->u['mona'])->get(route('requests.show', $r))->assertForbidden();
        $this->actingAs($this->u['mona'])->get(route('requests.compare', $r))->assertForbidden();
    }

    public function test_request_lists_are_private_and_filterable(): void
    {
        $flow = app(RequestWorkflow::class);
        $a = $flow->submit($this->u['youssef'], $this->expense, 'Mine one', $this->payload());
        $flow->submit($this->u['mona'], $this->expense, 'Mona one', $this->payload());
        $flow->decide($a, $this->u['sara'], 1, Decision::Reject, 'No');

        $this->actingAs($this->u['youssef'])->get(route('requests.index'))->assertSee('Mine one')->assertDontSee('Mona one');
        $this->actingAs($this->u['youssef'])->get(route('requests.index', ['scope' => 'all']))->assertDontSee('Mona one');
        $this->actingAs($this->u['admin'])->get(route('requests.index', ['scope' => 'all']))->assertSee('Mine one')->assertSee('Mona one');
        $this->actingAs($this->u['admin'])->get(route('requests.index', ['scope' => 'all', 'status' => 'rejected']))->assertSee('Mine one')->assertDontSee('Mona one');
        $this->actingAs($this->u['admin'])->get(route('requests.index', ['scope' => 'all', 'type' => $this->expense->id + 99]))->assertDontSee('Mine one');
    }

    public function test_the_compare_page_shows_changed_fields_side_by_side(): void
    {
        $flow = app(RequestWorkflow::class);
        $r = $flow->submit($this->u['youssef'], $this->expense, 'Taxi', $this->payload(['amount' => 900]));
        $r = $flow->decide($r, $this->u['sara'], 1, Decision::RequestChanges, 'Too high');
        $flow->resubmit($r, $this->u['youssef'], 'Taxi', $this->payload(['amount' => 650]), 'Lowered');

        $html = $this->actingAs($this->u['sara'])->get(route('requests.compare', $r))->assertOk()
            ->assertSee('Version 1')->assertSee('Version 2')->assertSee('900')->assertSee('650')->assertSee('Lowered')->getContent();
        $this->assertSame(1, substr_count($html, 'badge warn'), 'Only the amount changed.');

        $this->actingAs($this->u['sara'])->get(route('requests.compare', [$r, 'from' => 1, 'to' => 9]))->assertNotFound();
    }

    public function test_the_version_differ_reports_only_real_changes(): void
    {
        $d = app(VersionDiffer::class);

        $this->assertSame([], $d->diff($this->expense, 'A', ['amount' => 500, 'reason' => 'x'], 'A', ['amount' => '500.00', 'reason' => ' x ']));

        $changes = $d->diff($this->expense, 'A', ['amount' => 500, 'reason' => 'x'], 'B', ['amount' => 500, 'reason' => '']);
        $this->assertSame(['Title', 'Reason'], array_column($changes, 'label'));
        $this->assertNull($changes[1]['new']);
    }

    public function test_the_dashboard_counts_are_per_person(): void
    {
        $flow = app(RequestWorkflow::class);
        $flow->submit($this->u['youssef'], $this->expense, 'Taxi', $this->payload());

        $this->actingAs($this->u['sara'])->get(route('dashboard'))->assertOk()->assertSee('Waiting on me');
        $this->assertSame(1, ApprovalRequest::query()->waitingOn([$this->u['sara']->id])->count());
        $this->assertSame(0, ApprovalRequest::query()->waitingOn([$this->u['omar']->id])->count());
    }

    public function test_chain_admin_is_admin_only_and_validated(): void
    {
        $this->actingAs($this->u['sara'])->get(route('types.index'))->assertForbidden();
        $this->actingAs($this->u['sara'])->put(route('types.update', $this->expense), ['sla_hours' => 5, 'steps' => []])->assertForbidden();

        $this->actingAs($this->u['admin'])->get(route('types.edit', $this->expense))->assertOk()->assertSee('Finance');
        $this->actingAs($this->u['admin'])->put(route('types.update', $this->expense), ['sla_hours' => 0, 'steps' => []])
            ->assertSessionHasErrors(['sla_hours', 'steps']);
        $this->actingAs($this->u['admin'])->put(route('types.update', $this->expense), [
            'sla_hours' => 12,
            'steps' => [
                ['name' => 'First', 'approver_id' => $this->u['omar']->id],
                ['name' => '', 'approver_id' => ''],
                ['name' => 'Second', 'approver_id' => $this->u['sara']->id],
            ],
        ])->assertRedirect();

        $this->assertSame(['First', 'Second'], $this->expense->steps()->pluck('name')->all());
        $this->assertSame([1, 2], $this->expense->steps()->pluck('position')->all());
        $this->assertSame(12, $this->expense->fresh()->sla_hours);
    }

    public function test_notices_page_lists_and_marks_read(): void
    {
        app(RequestWorkflow::class)->submit($this->u['youssef'], $this->expense, 'Taxi', $this->payload());

        $this->assertSame(1, $this->u['sara']->unreadNoticeCount());
        $this->actingAs($this->u['sara'])->get(route('notices.index'))->assertSee('is waiting for you');
        $this->actingAs($this->u['sara'])->post(route('notices.read'))->assertRedirect();
        $this->assertSame(0, $this->u['sara']->unreadNoticeCount());
    }

    public function test_error_pages_are_themed(): void
    {
        $this->get('/nope')->assertNotFound()->assertSee('Page not found')->assertSee('Abdallah Elhasany');
        $this->actingAs($this->u['mona'])->get(route('types.index'))->assertForbidden()->assertSee('You do not have access');
    }
}
