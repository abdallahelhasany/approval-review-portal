@extends('layouts.app')
@section('title', 'Waiting on me')
@section('content')
<div class="page-head">
    <div><h1>Waiting on me</h1><p>Requests whose current step is yours, oldest first. Delegated items are marked.</p></div>
</div>
@if($delegatedAway)
    <div class="notice-bar">You delegated your approvals to {{ $delegatedAway->delegate->name }} until {{ $delegatedAway->ends_on->format('j M Y') }}. Your own items are on their list, not yours.</div>
@endif
<div class="table-wrap">
    <table>
        <thead><tr><th>Request</th><th>Step</th><th>From</th><th>Waiting</th><th></th></tr></thead>
        <tbody>
        @forelse($requests as $r)
            <tr>
                <td class="title"><a href="{{ route('requests.show', $r) }}">{{ $r->title }}</a><div class="ref">{{ $r->reference }} · {{ $r->type->name }} · v{{ $r->current_version }}</div></td>
                <td>
                    {{ $r->stepNow->name }}
                    @if($r->stepNow->approver_id !== auth()->id())<div><x-badge tone="sky">Delegated by {{ $r->stepNow->approver->name }}</x-badge></div>@endif
                </td>
                <td>{{ $r->submitter->name }}</td>
                <td class="num">{{ $r->waiting_since->diffForHumans(null, true) }}
                    @if($r->overdue_flagged_at)<div><x-badge tone="warn">Too long</x-badge></div>@endif</td>
                <td style="text-align:right"><a class="btn secondary sm" href="{{ route('requests.show', $r) }}">Review</a></td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="empty"><strong>Nothing waiting on you</strong>New approvals appear here as soon as they reach your step.</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
