@extends('layouts.app')
@section('title', $req->reference)
@section('content')
<div class="page-head">
    <div>
        <div class="ref">{{ $req->reference }} · {{ $req->type->name }} · version {{ $req->current_version }}</div>
        <h1>{{ $req->title }}</h1>
        <p>Submitted by {{ $req->submitter->name }} on {{ $req->submitted_at->format('j M Y, H:i') }}</p>
    </div>
    <div class="btn-row">
        <x-badge :tone="$req->status->tone()">{{ $req->status->label() }}</x-badge>
        @if($req->overdue_flagged_at)<x-badge tone="warn">Waiting too long</x-badge>@endif
        @can('revise', $req)<a class="btn" href="{{ route('requests.edit', $req) }}">Revise and resubmit</a>@endcan
        @can('withdraw', $req)
            <form method="post" action="{{ route('requests.withdraw', $req) }}" class="inline" onsubmit="return confirm('Withdraw this request?')">@csrf<button class="btn danger" type="submit">Withdraw</button></form>
        @endcan
    </div>
</div>

@if($req->status->value === 'pending' && $current)
    <div class="notice-bar" style="background:rgba(51,104,160,.07);border-color:rgba(51,104,160,.25);color:var(--brand-ink)">
        Waiting at step {{ $current->position }}, "{{ $current->name }}", with {{ $current->approver->name }}@if($coveredBy), covered by {{ $coveredBy->delegate->name }} until {{ $coveredBy->ends_on->format('j M Y') }}@endif.
        Waiting for {{ $req->waiting_since->diffForHumans(null, true) }}; flagged after {{ $req->type->sla_hours }} hours.
    </div>
@endif

<div class="split">
    <div class="stack">
        <div class="card">
            <div class="card-head"><h2>Details</h2>
                @if($versions->count() > 1)<a class="small" href="{{ route('requests.compare', $req) }}">Compare versions</a>@endif
            </div>
            <dl class="kv">
                <dt>Title</dt><dd>{{ $version->title }}</dd>
                @foreach($req->type->fields as $field)
                    <dt>{{ $field['label'] }}</dt>
                    <dd>{{ ($version->data[$field['key']] ?? '') !== '' ? $version->data[$field['key']] : '-' }}</dd>
                @endforeach
                @if($version->note)<dt>Change note</dt><dd>{{ $version->note }}</dd>@endif
            </dl>
            @if($version->changes)
                <hr class="sep">
                <div class="small muted" style="margin-bottom:8px">Changed since version {{ $version->number - 1 }}</div>
                @foreach($version->changes as $c)
                    <div class="small" style="margin-bottom:4px"><strong>{{ $c['label'] }}</strong>: <span class="muted">{{ $c['old'] ?? 'empty' }}</span> to {{ $c['new'] ?? 'empty' }}</div>
                @endforeach
            @endif
        </div>

        @if($canDecide)
            <div class="card">
                <h2 style="margin-bottom:4px">Your decision</h2>
                <p class="muted">
                    You are deciding step {{ $current->position }}, "{{ $current->name }}"@if($onBehalfOf), on behalf of {{ $onBehalfOf->name }} (delegated)@endif.
                </p>
                <form method="post" action="{{ route('requests.decide', [$req, $current->position]) }}">
                    @csrf
                    <div class="field">
                        <label for="comment">Comment</label>
                        <textarea id="comment" name="comment">{{ old('comment') }}</textarea>
                        <div class="hint">Optional when approving. Required to reject or ask for changes.</div>
                        @error('comment')<div class="err">{{ $message }}</div>@enderror
                        @error('decision')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="btn-row">
                        <button class="btn" type="submit" name="decision" value="approve">Approve</button>
                        <button class="btn secondary" type="submit" name="decision" value="request_changes">Request changes</button>
                        <button class="btn danger" type="submit" name="decision" value="reject">Reject</button>
                    </div>
                </form>
            </div>
        @endif

        <div class="card">
            <h2 style="margin-bottom:16px">Timeline</h2>
            <ul class="timeline">
                @foreach($events as $e)
                    @php
                        $who = $e->actor?->name ?? 'The portal';
                        $step = $e->step_position ? 'step '.$e->step_position.($e->meta['step'] ?? false ? ' ("'.$e->meta['step'].'")' : '') : null;
                        $line = match ($e->action) {
                            'submitted' => "$who submitted the request",
                            'approved' => "$who approved $step".($e->onBehalfOf ? ', on behalf of '.$e->onBehalfOf->name : ''),
                            'rejected' => "$who rejected $step".($e->onBehalfOf ? ', on behalf of '.$e->onBehalfOf->name : ''),
                            'changes_requested' => "$who asked for changes at $step".($e->onBehalfOf ? ', on behalf of '.$e->onBehalfOf->name : ''),
                            'resubmitted' => "$who submitted version {$e->version}, back at step ".($e->meta['restart_position'] ?? '?'),
                            'withdrawn' => "$who withdrew the request",
                            'delegated' => "{$e->onBehalfOf?->name} delegated their approvals to ".($e->meta['delegate'] ?? 'someone').' until '.\Carbon\Carbon::parse($e->meta['ends_on'])->format('j M Y'),
                            'delegation_ended' => "$who ended the delegation from {$e->onBehalfOf?->name} to ".($e->meta['delegate'] ?? 'someone'),
                            'flagged_overdue' => 'Flagged: waiting '.($e->meta['waiting_hours'] ?? '?').' hours at '.$step.', limit '.($e->meta['sla_hours'] ?? '?').' hours',
                            default => "$who: {$e->action}",
                        };
                    @endphp
                    <li>
                        <div>{{ $line }} <span class="muted small">(v{{ $e->version }})</span></div>
                        @if($e->comment)<div class="quote">{{ $e->comment }}</div>@endif
                        <div class="when">{{ $e->created_at->format('j M Y, H:i') }}</div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <h3 style="margin-bottom:14px">Approval chain</h3>
            <ol class="chain">
                @foreach($steps as $s)
                    @php $isNow = $current && $s->position === $current->position; @endphp
                    <li>
                        <span class="dot {{ $isNow ? 'now' : $s->status->tone() }}">{{ $s->position }}</span>
                        <div class="body">
                            <div class="name">{{ $s->name }}</div>
                            <div class="small muted">{{ $s->approver->name }}</div>
                            <div style="margin-top:4px">
                                @if($isNow)<x-badge tone="brand">Current step</x-badge>
                                @elseif($s->status->value !== 'pending')<x-badge :tone="$s->status->tone()">{{ $s->status->label() }}</x-badge>
                                @else<span class="small muted">Not started</span>@endif
                            </div>
                            @if($s->acted_at)
                                <div class="small muted" style="margin-top:4px">
                                    {{ $s->actedBy?->name }}@if($s->onBehalfOf) for {{ $s->onBehalfOf->name }}@endif, {{ $s->acted_at->format('j M, H:i') }}
                                </div>
                                @if($s->comment)<div class="quote">{{ $s->comment }}</div>@endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
        <div class="card">
            <h3 style="margin-bottom:12px">Versions</h3>
            @foreach($versions->reverse() as $v)
                <div style="padding:8px 0;border-bottom:1px solid var(--line)">
                    <strong>Version {{ $v->number }}</strong> @if($v->number === $req->current_version)<x-badge tone="brand">Current</x-badge>@endif
                    <div class="small muted">{{ $v->author->name }}, {{ $v->created_at->format('j M Y, H:i') }}</div>
                    @if($v->number > 1)<a class="small" href="{{ route('requests.compare', [$req, 'from' => $v->number - 1, 'to' => $v->number]) }}">What changed</a>@endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
