@extends('layouts.app')
@section('title', 'Requests')
@section('content')
<div class="page-head">
    <div><h1>{{ $scope === 'all' ? 'All requests' : 'My requests' }}</h1><p>Filter by status, type or requests that waited too long.</p></div>
    <a class="btn" href="{{ route('requests.create') }}">New request</a>
</div>
@if(auth()->user()->isAdmin())
    <div class="tabs">
        <a href="{{ route('requests.index', ['scope' => 'mine']) }}" @class(['active' => $scope === 'mine'])>Mine</a>
        <a href="{{ route('requests.index', ['scope' => 'all']) }}" @class(['active' => $scope === 'all'])>Everyone</a>
    </div>
@endif
<form method="get" class="filters">
    <input type="hidden" name="scope" value="{{ $scope }}">
    <div><label for="status">Status</label>
        <select id="status" name="status"><option value="">Any</option>
            @foreach($statuses as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach
        </select></div>
    <div><label for="type">Type</label>
        <select id="type" name="type"><option value="">Any</option>
            @foreach($types as $t)<option value="{{ $t->id }}" @selected((int) request('type') === $t->id)>{{ $t->name }}</option>@endforeach
        </select></div>
    <div><label for="flag">Flag</label>
        <select id="flag" name="flag"><option value="">None</option><option value="overdue" @selected(request('flag') === 'overdue')>Waiting too long</option></select></div>
    <button class="btn secondary" type="submit">Filter</button>
</form>
@include('partials.request-table', ['requests' => $requests])
@include('partials.pager', ['paginator' => $requests])
@endsection
