@extends('layouts.plain')
@section('title', 'You do not have access to this page')
@section('content')
<div class="errorpage card">
    <div class="code">403</div>
    <h1>You do not have access to this page</h1>
    <p style="margin-top:8px">Your account is not allowed to see this. If you think it should be, ask an admin.</p>
    <a class="btn secondary" href="{{ url('/') }}">Back to overview</a>
</div>
@endsection
