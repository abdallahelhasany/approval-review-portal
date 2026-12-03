@extends('layouts.plain')
@section('title', 'Page not found')
@section('content')
<div class="errorpage card">
    <div class="code">404</div>
    <h1>Page not found</h1>
    <p style="margin-top:8px">The page you are looking for does not exist or was moved.</p>
    <a class="btn secondary" href="{{ url('/') }}">Back to overview</a>
</div>
@endsection
