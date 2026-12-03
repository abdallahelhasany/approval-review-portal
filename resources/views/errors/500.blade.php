@extends('layouts.plain')
@section('title', 'Something went wrong')
@section('content')
<div class="errorpage card">
    <div class="code">500</div>
    <h1>Something went wrong</h1>
    <p style="margin-top:8px">It is on our side. The error was logged. Try again in a moment.</p>
    <a class="btn secondary" href="{{ url('/') }}">Back to overview</a>
</div>
@endsection
