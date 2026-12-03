<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Approvals') | Approval &amp; Review Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Source+Serif+4:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@php
    $me = auth()->user();
    $inboxCount = $me ? \App\Models\ApprovalRequest::query()->waitingOn(app(\App\Services\ApproverResolver::class)->actingIds($me))->where('submitter_id', '!=', $me->id)->count() : 0;
    $unread = $me ? $me->unreadNoticeCount() : 0;
@endphp
<header class="header">
    <div class="header-in">
        <div class="brand"><a href="{{ $me ? route('dashboard') : route('login') }}">Abdallah Elhasany</a><span>Approval &amp; Review Portal</span></div>
        @auth
            <nav class="nav">
                <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Overview</a>
                <a href="{{ route('inbox') }}" @class(['active' => request()->routeIs('inbox')])>Waiting on me @if($inboxCount)<span class="count">{{ $inboxCount }}</span>@endif</a>
                <a href="{{ route('requests.index') }}" @class(['active' => request()->routeIs('requests.index', 'requests.show', 'requests.edit', 'requests.compare')])>Requests</a>
                <a href="{{ route('requests.create') }}" @class(['active' => request()->routeIs('requests.create')])>New request</a>
                <a href="{{ route('delegations.index') }}" @class(['active' => request()->routeIs('delegations.*')])>Delegation</a>
                @can('viewAny', \App\Models\RequestType::class)
                    <a href="{{ route('types.index') }}" @class(['active' => request()->routeIs('types.*')])>Chains</a>
                @endcan
            </nav>
            <div class="who">
                <a href="{{ route('notices.index') }}">Notices @if($unread)<span class="count">{{ $unread }}</span>@endif</a>
                <span>{{ $me->name }}</span>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="btn quiet sm" type="submit">Sign out</button></form>
            </div>
        @endauth
    </div>
</header>
<main class="main">
    @if(session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
    @if($errors->has('decision'))<div class="flash error" role="alert">{{ $errors->first('decision') }}</div>@endif
    @yield('content')
</main>
<footer class="footer">Abdallah Elhasany | عبدالله الحسني</footer>
</body>
</html>
