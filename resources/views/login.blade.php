@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div class="login">
    <div class="card">
        <h1>Sign in</h1>
        <p class="muted">Approval and review for expenses, leave, content and purchases.</p>
        <form method="post" action="{{ url('/login') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                @error('email')<div class="err">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required>
                @error('password')<div class="err">{{ $message }}</div>@enderror
            </div>
            <label class="check field"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            <button class="btn" type="submit" style="width:100%">Sign in</button>
        </form>
    </div>
    <p class="demo-note">Demo accounts: <code>admin@approvals.test</code>, <code>sara@approvals.test</code>, <code>omar@approvals.test</code>, <code>youssef@approvals.test</code><br>Password: <code>password</code></p>
</div>
@endsection
