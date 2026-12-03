@extends('layouts.app')
@section('title', 'New request')
@section('content')
<div class="page-head"><div><h1>New request</h1><p>Pick a type. It follows that type's approval chain, one step at a time.</p></div></div>
<div class="tabs">
    @foreach($types as $t)<a href="{{ route('requests.create', ['type' => $t->id]) }}" @class(['active' => $type && $type->id === $t->id])>{{ $t->name }}</a>@endforeach
</div>
@if(! $type)
    <div class="empty"><strong>Choose a request type</strong>Each type has its own fields and approvers.</div>
@else
    <div class="split">
        <div class="card">
            <h2 style="margin-bottom:4px">{{ $type->name }}</h2>
            <p class="muted">{{ $type->description }}</p>
            <form method="post" action="{{ route('requests.store', $type) }}">
                @csrf
                <div class="field">
                    <label for="title">Title</label>
                    <input id="title" type="text" name="title" value="{{ old('title') }}" maxlength="160" required>
                    @error('title')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div class="form-grid">
                    @foreach($type->fields as $field)@include('partials.field-input', ['field' => $field, 'values' => []])@endforeach
                </div>
                <div class="btn-row"><button class="btn" type="submit">Submit for approval</button><a class="btn quiet" href="{{ route('requests.index') }}">Cancel</a></div>
            </form>
        </div>
        <div class="card">
            <h3 style="margin-bottom:14px">Approval chain</h3>
            <ol class="chain">
                @foreach($type->steps as $s)
                    <li><span class="dot">{{ $s->position }}</span><div class="body"><div class="name">{{ $s->name }}</div><div class="small muted">{{ $s->approver->name }}</div></div></li>
                @endforeach
            </ol>
            <hr class="sep">
            <p class="small muted" style="margin:0">Reminder flag after {{ $type->sla_hours }} hours without a decision at a step.</p>
        </div>
    </div>
@endif
@endsection
