@extends('layouts.app')
@section('title', 'Chains')
@section('content')
<div class="page-head"><div><h1>Approval chains</h1><p>Who approves each request type, and in which order.</p></div></div>
<div class="grid cols-2">
@foreach($types as $t)
    <div class="card">
        <div class="card-head"><div><h2>{{ $t->name }}</h2><div class="small muted">{{ $t->description }}</div></div><a class="btn secondary sm" href="{{ route('types.edit', $t) }}">Edit</a></div>
        <ol class="chain">
            @foreach($t->steps as $s)
                <li><span class="dot">{{ $s->position }}</span><div class="body"><div class="name">{{ $s->name }}</div><div class="small muted">{{ $s->approver->name }}</div></div></li>
            @endforeach
        </ol>
        <hr class="sep"><div class="small muted">Flag after {{ $t->sla_hours }} hours waiting at a step.</div>
    </div>
@endforeach
</div>
@endsection
