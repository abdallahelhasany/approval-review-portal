<?php

namespace Database\Seeders;

use App\Enums\Decision;
use App\Models\ApprovalRequest;
use App\Models\RequestType;
use App\Models\User;
use App\Services\DelegationService;
use App\Services\OverdueFlagger;
use App\Services\RequestWorkflow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $people = collect([
            ['key' => 'admin', 'name' => 'Admin', 'job_title' => 'Portal administrator', 'email' => 'admin@approvals.test', 'role' => 'admin'],
            ['key' => 'sara', 'name' => 'Sara Mahmoud', 'job_title' => 'Operations manager', 'email' => 'sara@approvals.test'],
            ['key' => 'omar', 'name' => 'Omar Fathy', 'job_title' => 'Finance lead', 'email' => 'omar@approvals.test'],
            ['key' => 'layla', 'name' => 'Layla Hassan', 'job_title' => 'Director', 'email' => 'layla@approvals.test'],
            ['key' => 'nour', 'name' => 'Nour Samir', 'job_title' => 'HR partner', 'email' => 'nour@approvals.test'],
            ['key' => 'mona', 'name' => 'Mona Adel', 'job_title' => 'Managing editor', 'email' => 'mona@approvals.test'],
            ['key' => 'youssef', 'name' => 'Youssef Karam', 'job_title' => 'Account executive', 'email' => 'youssef@approvals.test'],
            ['key' => 'hana', 'name' => 'Hana Tarek', 'job_title' => 'Content writer', 'email' => 'hana@approvals.test'],
        ])->mapWithKeys(fn ($p) => [$p['key'] => User::create([
            'name' => $p['name'], 'job_title' => $p['job_title'], 'email' => $p['email'],
            'role' => $p['role'] ?? 'member', 'password' => 'password',
        ])]);

        $types = $this->types($people);
        $workflow = app(RequestWorkflow::class);
        $delegations = app(DelegationService::class);
        $base = now();
        $at = fn (int $daysAgo, string $time) => Carbon::setTestNow($base->copy()->subDays($daysAgo)->setTimeFromTimeString($time));

        // 1. Approved expense, all three steps.
        $at(9, '10:00');
        $r = $workflow->submit($people['youssef'], $types['expense'], 'Client dinner, Nile Hotel', ['amount' => 1850, 'category' => 'Client entertainment', 'description' => 'Dinner with the Delta Foods procurement team after the contract signing.']);
        $at(9, '15:30');
        $workflow->decide($r, $people['sara'], 1, Decision::Approve, 'Within the client budget.');
        $at(8, '11:10');
        $workflow->decide($r, $people['omar'], 2, Decision::Approve, null);
        $at(7, '09:20');
        $workflow->decide($r, $people['layla'], 3, Decision::Approve, 'Fine.');

        // 2. Expense stuck at finance for a long time (flagged).
        $at(6, '09:00');
        $r = $workflow->submit($people['hana'], $types['expense'], 'Photography course fees', ['amount' => 4200, 'category' => 'Training', 'description' => 'Two day workshop on editorial photography, needed for the Q1 magazine series.']);
        $at(6, '13:45');
        $workflow->decide($r, $people['sara'], 1, Decision::Approve, 'Good for the content team.');

        // 3. Content publish: changes requested, then resubmitted as version 2 (restarts at the editor step).
        $at(5, '09:30');
        $r = $workflow->submit($people['hana'], $types['content'], 'Ramadan hours announcement', ['channel' => 'Website', 'body' => 'Our offices will run short hours during Ramadan. See you after Eid.', 'publish_on' => now()->addDays(3)->toDateString()]);
        $at(4, '12:00');
        $workflow->decide($r, $people['mona'], 1, Decision::RequestChanges, 'Please state the exact hours and the first day, and drop the Eid line.');
        $at(3, '10:15');
        $workflow->resubmit($r, $people['hana'], 'Ramadan hours announcement', ['channel' => 'Website', 'body' => 'From Monday our offices are open 10:00 to 16:00 during Ramadan.', 'publish_on' => now()->addDays(3)->toDateString()], 'Added the exact hours and removed the Eid line.');

        // 4. Rejected purchase.
        $at(4, '14:00');
        $r = $workflow->submit($people['youssef'], $types['purchase'], 'Standing desk for home office', ['item' => 'Motorised standing desk', 'vendor' => 'Office Plus', 'amount' => 14500, 'justification' => 'Ergonomic setup for remote days.']);
        $at(3, '09:10');
        $workflow->decide($r, $people['sara'], 1, Decision::Approve, null);
        $at(2, '16:40');
        $workflow->decide($r, $people['omar'], 2, Decision::Reject, 'Home office equipment is outside the purchase policy. Use the office desk pool.');

        // 5. Sara goes on leave and delegates to Mona; leave and purchase requests are waiting on her.
        $at(2, '09:00');
        $r = $workflow->submit($people['youssef'], $types['leave'], 'Annual leave, 14 to 18 Dec', ['from' => now()->addDays(11)->toDateString(), 'to' => now()->addDays(15)->toDateString(), 'days' => 5, 'reason' => 'Family trip, handover to Hana is ready.']);
        $at(1, '11:00');
        $workflow->submit($people['hana'], $types['purchase'], 'Two monitors for the content desk', ['item' => '27 inch monitor x 2', 'vendor' => 'Tech Hub', 'amount' => 9800, 'justification' => 'Proofing layouts side by side.']);
        $at(0, '09:00');
        $delegations->create($people['sara'], $people['mona'], now()->startOfDay(), now()->addDays(7), 'Annual leave');

        // 6. Fresh requests.
        $at(0, '09:30');
        $workflow->submit($people['youssef'], $types['expense'], 'Taxi to Alexandria client visit', ['amount' => 640, 'category' => 'Travel', 'description' => 'Return taxi, two people, receipts attached to the finance folder.']);

        Carbon::setTestNow();
        app(OverdueFlagger::class)->run();
    }

    /** @return array<string, RequestType> */
    private function types($p): array
    {
        $text = fn ($key, $label, $required = true) => ['key' => $key, 'label' => $label, 'type' => 'text', 'required' => $required];
        $area = fn ($key, $label) => ['key' => $key, 'label' => $label, 'type' => 'textarea', 'required' => true];
        $num = fn ($key, $label) => ['key' => $key, 'label' => $label, 'type' => 'number', 'required' => true];

        $defs = [
            'expense' => ['Expense claim', 'EXP', 'Reimbursement for money you spent for work.', 48, [
                $num('amount', 'Amount (EGP)'),
                ['key' => 'category', 'label' => 'Category', 'type' => 'select', 'required' => true, 'options' => ['Travel', 'Training', 'Client entertainment', 'Supplies', 'Other']],
                $area('description', 'What was it for'),
            ], [['Line manager', 'sara'], ['Finance review', 'omar'], ['Director sign-off', 'layla']]],
            'leave' => ['Leave request', 'LEV', 'Time off, with dates and a handover.', 72, [
                ['key' => 'from', 'label' => 'First day', 'type' => 'date', 'required' => true],
                ['key' => 'to', 'label' => 'Last day', 'type' => 'date', 'required' => true, 'after_or_equal' => 'from'],
                $num('days', 'Working days'),
                $area('reason', 'Reason and handover'),
            ], [['Line manager', 'sara'], ['HR check', 'nour']]],
            'content' => ['Content publish', 'PUB', 'Review before something goes live.', 24, [
                ['key' => 'channel', 'label' => 'Channel', 'type' => 'select', 'required' => true, 'options' => ['Website', 'Newsletter', 'Social media', 'Press']],
                $area('body', 'Copy'),
                ['key' => 'publish_on', 'label' => 'Publish on', 'type' => 'date', 'required' => true],
            ], [['Editorial review', 'mona'], ['Director sign-off', 'layla']]],
            'purchase' => ['Purchase request', 'PUR', 'Buying equipment or services for the team.', 48, [
                $text('item', 'Item'),
                $text('vendor', 'Vendor'),
                $num('amount', 'Estimated cost (EGP)'),
                $area('justification', 'Why it is needed'),
            ], [['Line manager', 'sara'], ['Finance review', 'omar'], ['Director sign-off', 'layla']]],
        ];

        $out = [];
        foreach ($defs as $key => [$name, $prefix, $desc, $sla, $fields, $chain]) {
            $type = RequestType::create(['key' => $key, 'name' => $name, 'prefix' => $prefix, 'description' => $desc, 'sla_hours' => $sla, 'fields' => $fields]);
            foreach ($chain as $i => [$stepName, $who]) {
                $type->steps()->create(['position' => $i + 1, 'name' => $stepName, 'approver_id' => $p[$who]->id]);
            }
            $out[$key] = $type;
        }

        return $out;
    }
}
