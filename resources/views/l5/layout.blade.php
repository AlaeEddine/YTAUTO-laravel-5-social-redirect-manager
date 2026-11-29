<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title', 'Dashboard') — YTautomation L5</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="l5">
<header class="topbar">
    <div class="brand">
        <span class="badge">L5</span>
        <span>YTautomation — Social Redirect Manager</span>
    </div>
    <nav class="nav">
        <a href="{{ route('l5.dashboard') }}" @class(['active' => request()->routeIs('l5.dashboard')])>Vue générale</a>
        <a href="{{ route('l5.videos') }}" @class(['active' => request()->routeIs('l5.videos*')])>Vidéos détectées</a>
        <a href="{{ route('l5.campaigns') }}" @class(['active' => request()->routeIs('l5.campaigns*')])>Campagnes</a>
        <a href="{{ route('l5.posts') }}" @class(['active' => request()->routeIs('l5.posts*')])>Publications</a>
        <a href="{{ route('l5.accounts') }}" @class(['active' => request()->routeIs('l5.accounts*')])>Comptes</a>
        <a href="{{ route('l5.capabilities') }}" @class(['active' => request()->routeIs('l5.capabilities')])>Matrice API</a>
        <a href="{{ route('l5.errors') }}" @class(['active' => request()->routeIs('l5.errors')])>Erreurs</a>
        <a href="{{ route('l5.settings') }}" @class(['active' => request()->routeIs('l5.settings*')])>Paramètres</a>
    </nav>
    <form method="POST" action="{{ route('l5.logout') }}">
        @csrf
        <button class="btn small">Déconnexion</button>
    </form>
</header>

<main class="container">
    @if (session('status'))
        <div class="flash ok">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="flash ko">{{ session('error') }}</div>
    @endif

    @yield('content')
</main>

<footer class="foot">
    L5 · base partagée <code>joboffers</code> · tables <code>l5_*</code> ·
    fuseau {{ config('app.timezone') }} ·
    tracking {{ config('ytauto.tracking.public_base_url') ? 'actif' : 'non configuré (liens directs)' }}
</footer>
</body>
</html>
