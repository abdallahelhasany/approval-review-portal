@extends('layouts.app')
@section('title', 'Notices')
@section('content')
<div class="page-head"><div><h1>Notices</h1><p>Reminders and decisions that concern you.</p></div>
    <form method="post" action="{{ route('notices.read') }}">@csrf<button class="btn secondary" type="submit">Mark all read</button></form></div>
<div class="card">
    @forelse($notices as $n)
        <div style="padding:12px 0;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;gap:16px">
            <div>@if($n->approval_request_id)<a href="{{ route('requests.show', $n->approval_request_id) }}">{{ $n->message }}</a>@else{{ $n->message }}@endif
                <div class="small muted">{{ $n->created_at->format('j M Y, H:i') }}</div></div>
            @if(! $n->read_at)<x-badge tone="brand">New</x-badge>@endif
        </div>
    @empty
        <div class="empty"><strong>No notices</strong>You are up to date.</div>
    @endforelse
</div>
@include('partials.pager', ['paginator' => $notices])
@endsection
