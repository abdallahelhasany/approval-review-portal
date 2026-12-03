@extends('layouts.plain')
@section('title', 'Back shortly')
@section('content')
<div class="errorpage card">
    <div class="code">503</div>
    <h1>Back shortly</h1>
    <p style="margin-top:8px">The portal is being updated. Please try again in a few minutes.</p>
    <a class="btn secondary" href="{{ url('/') }}">Back to overview</a>
</div>
@endsection
