<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Approval &amp; Review Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Source+Serif+4:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="header"><div class="header-in"><div class="brand"><a href="{{ url('/') }}">Abdallah Elhasany</a><span>Approval &amp; Review Portal</span></div></div></header>
<main class="main">@yield('content')</main>
<footer class="footer">Abdallah Elhasany | عبدالله الحسني</footer>
</body>
</html>
