<!DOCTYPE html>
<html lang="fr" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Tableau de bord') · FobsDev Admin</title>

    @include('dashboard.partials.theme')
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="FobsDev">
    <link rel="manifest" href="/manifest.json">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">

    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
    @yield('styles')
</head>
<body>
    @php
        $nav = [
            ['group' => null, 'items' => [
                ['route' => 'dashboard.index', 'match' => 'dashboard.index', 'icon' => 'sun', 'label' => 'Aujourd’hui', 'count' => $navCounts['today'], 'hint' => 'à faire ou en retard'],
                ['route' => 'dashboard.tasks.index', 'match' => 'dashboard.tasks.*', 'icon' => 'check2-square', 'label' => 'Tâches'],
            ]],
            ['group' => 'Clients', 'items' => [
                ['route' => 'dashboard.leads.index', 'match' => 'dashboard.leads.*', 'icon' => 'crosshair', 'label' => 'Prospects'],
                ['route' => 'dashboard.whatsapp', 'match' => 'dashboard.whatsapp*', 'icon' => 'whatsapp', 'label' => 'Prospection WhatsApp'],
                ['route' => 'dashboard.conversations', 'match' => 'dashboard.conversations', 'icon' => 'chat-left-text', 'label' => 'Conversations', 'count' => $navCounts['assistant'], 'hint' => 'questions de l’IA pour vous'],
                ['route' => 'dashboard.assistant', 'match' => 'dashboard.assistant*', 'icon' => 'robot', 'label' => 'Assistant IA'],
                ['route' => 'dashboard.quotes.index', 'match' => 'dashboard.quotes.*', 'icon' => 'file-earmark-text', 'label' => 'Devis', 'count' => $navCounts['quotes'], 'hint' => 'nouveaux'],
                ['route' => 'dashboard.contacts.index', 'match' => 'dashboard.contacts.*', 'icon' => 'envelope', 'label' => 'Messages', 'count' => $navCounts['contacts'], 'hint' => 'non lus'],
                ['route' => 'dashboard.projects.index', 'match' => ['dashboard.projects.*', 'dashboard.payments.*'], 'icon' => 'briefcase', 'label' => 'Projets'],
            ]],
            ['group' => 'Argent', 'items' => [
                ['route' => 'dashboard.accounting.index', 'match' => 'dashboard.accounting.*', 'icon' => 'cash-coin', 'label' => 'Comptabilité'],
            ]],
            ['group' => 'Site', 'items' => [
                ['route' => 'dashboard.portfolio.index', 'match' => 'dashboard.portfolio.*', 'icon' => 'collection', 'label' => 'Portfolio'],
            ]],
            ['group' => 'Réglages', 'items' => [
                ['route' => 'dashboard.notifications', 'match' => 'dashboard.notifications', 'icon' => 'bell', 'label' => 'Notifications'],
                ['route' => 'dashboard.ai', 'match' => 'dashboard.ai*', 'icon' => 'key', 'label' => 'Accès IA'],
            ]],
        ];
        $user = auth()->user();
    @endphp

    <aside class="admin-sidebar" id="admin-sidebar" aria-label="Menu du tableau de bord">
        <a class="admin-brand" href="{{ route('dashboard.index') }}">
            <img src="/favicon.svg" alt="" width="40" height="40">
            <span><b>FobsDev</b><small>Administration</small></span>
        </a>

        <nav class="admin-nav">
            @foreach($nav as $section)
                @if($section['group'])<p class="admin-nav-group">{{ $section['group'] }}</p>@endif
                @foreach($section['items'] as $item)
                    @php $active = request()->routeIs(...(array) $item['match']); @endphp
                    <a href="{{ route($item['route']) }}" @class(['active' => $active]) @if($active) aria-current="page" @endif>
                        <i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i>
                        {{ $item['label'] }}
                        @if(($item['count'] ?? 0) > 0)
                            <span class="count" title="{{ $item['count'] }} {{ $item['hint'] }}">{{ $item['count'] }}<span class="visually-hidden"> {{ $item['hint'] }}</span></span>
                        @endif
                    </a>
                @endforeach
            @endforeach
            <a href="{{ url('/') }}" target="_blank" rel="noopener">
                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Voir fobs.dev
            </a>
        </nav>

        <div class="admin-user">
            <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name ?? 'A', 0, 1)) }}</span>
            <span>
                <b>{{ $user->name ?? 'Admin' }}</b>
                <small>{{ $user->email ?? '' }}</small>
            </span>
            <form action="{{ route('admin.logout') }}" method="POST" data-logout>
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Se déconnecter" aria-label="Se déconnecter">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                </button>
            </form>
        </div>
    </aside>
    <div class="admin-scrim" aria-hidden="true"></div>

    <div class="admin-main">
        <header class="admin-topbar">
            <button type="button" class="btn btn-outline-secondary burger" data-drawer-toggle aria-controls="admin-sidebar" aria-expanded="false" aria-label="Ouvrir le menu">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <h1>@yield('page-title', 'Tableau de bord')</h1>
            <div class="end">
                <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-globe2" aria-hidden="true"></i><span>Voir le site</span>
                </a>
            </div>
        </header>

        <main class="admin-content" id="contenu">
            @foreach(['success' => 'check-circle', 'error' => 'exclamation-octagon'] as $type => $icon)
                @if(session($type))
                    <div class="alert alert-{{ $type === 'error' ? 'danger' : 'success' }} alert-dismissible fade show" role="alert">
                        <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
                        <span>{{ session($type) }}</span>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
                    </div>
                @endif
            @endforeach

            @yield('content')
        </main>
    </div>

    {{-- Live WhatsApp sends: on the WhatsApp page, and anywhere else while messages are queued --}}
    @php($waPage = request()->routeIs('dashboard.whatsapp', 'dashboard.conversations'))
    @if(App\Services\WhatsApp::configured() && ($waPage || App\Services\Prospection::pending()['count']))
        <div hidden data-wa-live="{{ route('dashboard.whatsapp.live') }}" data-last="{{ session('wa_since') ?? App\Http\Controllers\WhatsAppController::exchanges()->max('id') ?? 0 }}" data-state="{{ App\Services\WhatsApp::status()['state'] }}" @if($waPage) data-always @endif></div>
    @endif

    <script src="https://www.gstatic.com/firebasejs/9.0.0/firebase-app-compat.js"></script>
    <script src="https://www.gstatic.com/firebasejs/9.0.0/firebase-messaging-compat.js"></script>
    <script src="{{ asset('assets/js/firebase-messaging.js') }}?v={{ filemtime(public_path('assets/js/firebase-messaging.js')) }}"></script>
    @yield('scripts')
    @stack('modals')
</body>
</html>
