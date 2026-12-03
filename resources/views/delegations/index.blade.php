@extends('layouts.app')
@section('title', 'Delegation')
@section('content')
<div class="page-head"><div><h1>Delegation</h1><p>Going away? Hand your pending approvals to someone for those dates. While it runs, only they can act on your steps.</p></div></div>
<div class="split">
    <div class="stack">
        <div class="card">
            <h2 style="margin-bottom:16px">My delegations</h2>
            <div class="table-wrap flat">
            <table>
                <thead><tr><th>To</th><th>Dates</th><th>State</th><th></th></tr></thead>
                <tbody>
                @forelse($given as $d)
                    <tr>
                        <td>{{ $d->delegate->name }}@if($d->reason)<div class="small muted">{{ $d->reason }}</div>@endif</td>
                        <td class="num">{{ $d->starts_on->format('j M') }} to {{ $d->ends_on->format('j M Y') }}</td>
                        <td><x-badge :tone="match($d->state()) { 'Active' => 'ok', 'Scheduled' => 'brand', default => 'muted' }">{{ $d->state() }}</x-badge></td>
                        <td style="text-align:right">
                            @if(in_array($d->state(), ['Active', 'Scheduled']))
                                <form method="post" action="{{ route('delegations.destroy', $d) }}" class="inline">@csrf @method('DELETE')<button class="btn quiet sm" type="submit">Revoke</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="empty"><strong>No delegations</strong>Your approvals are with you.</div></td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
        </div>
        <div class="card">
            <h2 style="margin-bottom:16px">Delegated to me</h2>
            @forelse($received as $d)
                <div style="padding:8px 0;border-bottom:1px solid var(--line)">
                    {{ $d->delegator->name }} <span class="muted small">{{ $d->starts_on->format('j M') }} to {{ $d->ends_on->format('j M Y') }}</span>
                    <x-badge :tone="$d->state() === 'Active' ? 'ok' : 'muted'">{{ $d->state() }}</x-badge>
                </div>
            @empty
                <p class="muted" style="margin:0">Nobody has delegated to you.</p>
            @endforelse
        </div>
    </div>
    <div class="card">
        <h3 style="margin-bottom:14px">Delegate my approvals</h3>
        <form method="post" action="{{ route('delegations.store') }}">
            @csrf
            <div class="field"><label for="delegate_id">Delegate to</label>
                <select id="delegate_id" name="delegate_id" required><option value="">Choose a person</option>
                    @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('delegate_id') === $p->id)>{{ $p->name }}</option>@endforeach
                </select>
                @error('delegate_id')<div class="err">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="starts_on">From</label><input id="starts_on" type="date" name="starts_on" value="{{ old('starts_on', now()->toDateString()) }}" required>@error('starts_on')<div class="err">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="ends_on">Until</label><input id="ends_on" type="date" name="ends_on" value="{{ old('ends_on') }}" required>@error('ends_on')<div class="err">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="reason">Reason</label><input id="reason" type="text" name="reason" value="{{ old('reason') }}" maxlength="255" placeholder="Annual leave">@error('reason')<div class="err">{{ $message }}</div>@enderror</div>
            <button class="btn" type="submit">Delegate</button>
        </form>
    </div>
</div>
@endsection
