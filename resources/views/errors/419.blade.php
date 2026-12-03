@extends('layouts.plain')
@section('title', 'This page expired')
@section('content')
<div class="errorpage card">
    <div class="code">419</div>
    <h1>This page expired</h1>
    <p style="margin-top:8px">Your session timed out. Go back, refresh the page and try again.</p>
    <a class="btn secondary" href="{{ url('/') }}">Back to overview</a>
</div>
@endsection
