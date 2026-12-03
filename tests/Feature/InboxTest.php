<?php

namespace Tests\Feature;

use App\Enums\Decision;
use App\Services\RequestWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_waiting_on_me_lists_only_requests_whose_current_step_is_mine(): void
    {
        $this->portal();
        $flow = app(RequestWorkflow::class);

        $atSara = $flow->submit($this->u['youssef'], $this->expense, 'At Sara', $this->payload());
        $atOmar = $flow->submit($this->u['youssef'], $this->expense, 'At Omar', $this->payload());
        $flow->decide($atOmar, $this->u['sara'], 1, Decision::Approve, null);
        $done = $flow->submit($this->u['youssef'], $this->expense, 'Rejected one', $this->payload());
        $flow->decide($done, $this->u['sara'], 1, Decision::Reject, 'No');

        $this->actingAs($this->u['sara'])->get(route('inbox'))
            ->assertSee('At Sara')->assertDontSee('At Omar')->assertDontSee('Rejected one');
        $this->actingAs($this->u['omar'])->get(route('inbox'))
            ->assertSee('At Omar')->assertDontSee('At Sara');
        $this->actingAs($this->u['layla'])->get(route('inbox'))
            ->assertDontSee('At Sara')->assertDontSee('At Omar')->assertSee('Nothing waiting on you');
        $this->actingAs($this->u['youssef'])->get(route('inbox'))->assertDontSee('At Sara');
        $this->assertNotNull($atSara);
    }

    public function test_the_inbox_is_ordered_oldest_first_and_counted_in_the_header(): void
    {
        $this->portal();
        $flow = app(RequestWorkflow::class);

        $this->travelTo(now()->subDays(2));
        $flow->submit($this->u['youssef'], $this->expense, 'Older request', $this->payload());
        $this->travelBack();
        $flow->submit($this->u['youssef'], $this->expense, 'Newer request', $this->payload());

        $html = $this->actingAs($this->u['sara'])->get(route('inbox'))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Newer request'), strpos($html, 'Older request'));
        $this->assertMatchesRegularExpression('/Waiting on me\s*<span class="count">2<\/span>/', $html);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('inbox'))->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_and_logout(): void
    {
        $this->portal();

        $this->post('/login', ['email' => 'sara@test.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'sara@test.test', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->u['sara']);
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
