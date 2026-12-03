@extends('layouts.app')
@section('title', 'Compare '.$req->reference)
@section('content')
<div class="page-head">
    <div><div class="ref">{{ $req->reference }}</div><h1>Compare versions</h1><p>{{ $req->title }}</p></div>
    <a class="btn secondary" href="{{ route('requests.show', $req) }}">Back to request</a>
</div>
<form method="get" class="filters">
    <div><label for="from">From version</label>
        <select id="from" name="from">@foreach($numbers as $n)<option value="{{ $n }}" @selected($n === $from->number)>Version {{ $n }}</option>@endforeach</select></div>
    <div><label for="to">To version</label>
        <select id="to" name="to">@foreach($numbers as $n)<option value="{{ $n }}" @selected($n === $to->number)>Version {{ $n }}</option>@endforeach</select></div>
    <button class="btn secondary" type="submit">Compare</button>
</form>
<div class="table-wrap">
    <table class="cmp">
        <thead><tr><th>Field</th><th>Version {{ $from->number }}</th><th>Version {{ $to->number }}</th></tr></thead>
        <tbody>
            @php $titleChanged = $from->title !== $to->title; @endphp
            <tr><td class="k">Title @if($titleChanged)<x-badge tone="warn">Changed</x-badge>@endif</td>
                <td @class(['old' => $titleChanged])>{{ $from->title }}</td><td @class(['new' => $titleChanged])>{{ $to->title }}</td></tr>
            @foreach($keys as $key)
                @php
                    $a = $from->data[$key] ?? null; $b = $to->data[$key] ?? null;
                    $changed = (string) $a !== (string) $b;
                @endphp
                <tr>
                    <td class="k">{{ $req->type->fieldLabel($key) }} @if($changed)<x-badge tone="warn">Changed</x-badge>@endif</td>
                    <td @class(['old' => $changed])>{{ ($a ?? '') !== '' ? $a : '-' }}</td>
                    <td @class(['new' => $changed])>{{ ($b ?? '') !== '' ? $b : '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@if($to->note)<div class="card" style="margin-top:16px"><h3 style="margin-bottom:8px">Change note for version {{ $to->number }}</h3><p style="margin:0">{{ $to->note }}</p></div>@endif
@endsection
