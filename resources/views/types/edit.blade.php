@extends('layouts.app')
@section('title', 'Edit '.$type->name)
@section('content')
<div class="page-head"><div><h1>{{ $type->name }} chain</h1><p>Steps run top to bottom. Leave a row's name empty to drop it. Requests already in review keep the chain they started with.</p></div>
    <a class="btn secondary" href="{{ route('types.index') }}">Back</a></div>
@php $rows = old('steps', $type->steps->map(fn ($s) => ['name' => $s->name, 'approver_id' => $s->approver_id])->all()); @endphp
<div class="card">
<form method="post" action="{{ route('types.update', $type) }}">
    @csrf @method('PUT')
    @for($i = 0; $i < 6; $i++)
        @php $row = $rows[$i] ?? ['name' => '', 'approver_id' => '']; @endphp
        <div class="step-edit">
            <div class="n">{{ $i + 1 }}</div>
            <div><label for="n{{ $i }}">Step name</label><input id="n{{ $i }}" type="text" name="steps[{{ $i }}][name]" value="{{ $row['name'] }}" maxlength="80">
                @error("steps.$i.name")<div class="err">{{ $message }}</div>@enderror</div>
            <div><label for="a{{ $i }}">Approver</label>
                <select id="a{{ $i }}" name="steps[{{ $i }}][approver_id]"><option value="">Choose</option>
                    @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) $row['approver_id'] === $p->id)>{{ $p->name }}</option>@endforeach
                </select>
                @error("steps.$i.approver_id")<div class="err">{{ $message }}</div>@enderror</div>
        </div>
    @endfor
    @error('steps')<div class="err" style="margin-bottom:12px">{{ $message }}</div>@enderror
    <div class="field" style="max-width:240px"><label for="sla_hours">Flag after (hours)</label><input id="sla_hours" type="number" min="1" max="720" name="sla_hours" value="{{ old('sla_hours', $type->sla_hours) }}">
        @error('sla_hours')<div class="err">{{ $message }}</div>@enderror</div>
    <button class="btn" type="submit">Save chain</button>
</form>
</div>
@endsection
