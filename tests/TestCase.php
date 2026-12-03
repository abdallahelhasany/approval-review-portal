<?php

namespace Tests;

use App\Models\RequestType;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** @var array<string, User> */
    protected array $u = [];

    protected RequestType $expense;

    /** Three-step expense chain: Sara, Omar, Layla. Youssef submits. */
    protected function portal(): void
    {
        foreach (['admin', 'sara', 'omar', 'layla', 'youssef', 'mona'] as $key) {
            $this->u[$key] = User::factory()->create(['name' => ucfirst($key), 'email' => "$key@test.test", 'role' => $key === 'admin' ? 'admin' : 'member']);
        }

        $this->expense = RequestType::create([
            'key' => 'expense', 'name' => 'Expense claim', 'prefix' => 'EXP', 'sla_hours' => 48,
            'fields' => [
                ['key' => 'amount', 'label' => 'Amount', 'type' => 'number', 'required' => true],
                ['key' => 'reason', 'label' => 'Reason', 'type' => 'textarea', 'required' => true],
            ],
        ]);
        foreach ([['Manager', 'sara'], ['Finance', 'omar'], ['Director', 'layla']] as $i => [$name, $who]) {
            $this->expense->steps()->create(['position' => $i + 1, 'name' => $name, 'approver_id' => $this->u[$who]->id]);
        }
    }

    protected function payload(array $override = []): array
    {
        return array_merge(['amount' => 500, 'reason' => 'Client lunch'], $override);
    }
}
