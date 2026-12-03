@extends('layouts.plain')
@section('title', 'Too many attempts')
@section('content')
<div class="errorpage card">
    <div class="code">429</div>
    <h1>Too many attempts</h1>
    <p style="margin-top:8px">Please wait a minute before trying again.</p>
    <a class="btn secondary" href="{{ url('/') }}">Back to overview</a>
</div>
@endsection
