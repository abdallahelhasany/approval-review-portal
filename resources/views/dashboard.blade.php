@extends('layouts.app')
@section('title', 'Overview')
@section('content')
<div class="page-head">
    <div><h1>Hello, {{ auth()->user()->name }}</h1><p>What needs you, and where your own requests stand.</p></div>
    <a class="btn" href="{{ route('requests.create') }}">New request</a>
</div>

@if($delegatedAway)
    <div class="notice-bar">Your approvals are delegated to {{ $delegatedAway->delegate->name }} until {{ $delegatedAway->ends_on->format('j M Y') }}. You cannot act on them until then.</div>
@endif

<div class="grid cols-4">
    <a class="card stat" href="{{ route('inbox') }}" style="text-decoration:none"><div class="v">{{ $waitingCount }}</div><div class="l">Waiting on me</div></a>
    <div class="card stat {{ $overdueOnMe ? 'warn' : '' }}"><div class="v">{{ $overdueOnMe }}</div><div class="l">Of those, waiting too long</div></div>
    <a class="card stat" href="{{ route('requests.index', ['status' => 'changes_requested']) }}" style="text-decoration:none"><div class="v">{{ $sentBack }}</div><div class="l">Sent back to me</div></a>
    <div class="card stat"><div class="v">{{ $inReview }}</div><div class="l">My requests in review ({{ $approved }} approved)</div></div>
</div>

<div class="grid cols-2" style="margin-top:16px">
    <div class="card">
        <div class="card-head"><h2>My recent requests</h2><a class="small" href="{{ route('requests.index') }}">All requests</a></div>
        @forelse($recent as $r)
            <div style="padding:10px 0;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;gap:12px">
                <div><a href="{{ route('requests.show', $r) }}">{{ $r->title }}</a><div class="ref">{{ $r->reference }}</div></div>
                <div><x-badge :tone="$r->status->tone()">{{ $r->status->label() }}</x-badge></div>
            </div>
        @empty
            <div class="empty"><strong>No requests yet</strong>Start one from New request.</div>
        @endforelse
    </div>
    <div class="card">
        <div class="card-head"><h2>Latest notices</h2><a class="small" href="{{ route('notices.index') }}">All notices</a></div>
        @forelse($notices as $n)
            <div style="padding:10px 0;border-bottom:1px solid var(--line)">
                @if($n->approval_request_id)<a href="{{ route('requests.show', $n->approval_request_id) }}">{{ $n->message }}</a>@else{{ $n->message }}@endif
                <div class="small muted">{{ $n->created_at->diffForHumans() }}</div>
            </div>
        @empty
            <div class="empty"><strong>All quiet</strong>Notices about your requests appear here.</div>
        @endforelse
    </div>
</div>

@if($stalled->isNotEmpty())
    <div class="card" style="margin-top:16px">
        <div class="card-head"><h2>Stalled across the portal</h2><a class="small" href="{{ route('requests.index', ['scope' => 'all', 'flag' => 'overdue']) }}">See all</a></div>
        @include('partials.request-table', ['requests' => $stalled])
    </div>
@endif
@endsection
