<!DOCTYPE html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#07100f">
    <title>Connexion · FobsDev Admin</title>
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.json">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body>
    <main class="login">
        <div class="login-card">
            <a class="admin-brand" href="{{ url('/') }}">
                <img src="/favicon.svg" alt="" width="40" height="40">
                <span><b>FobsDev</b><small>Administration</small></span>
            </a>
            <h1>Connexion</h1>
            <p class="lead">Accès réservé à l’administrateur du site.</p>

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
                    <div>@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.authenticate') }}" data-login>
                @csrf
                <div class="mb-3">
                    <label for="email" class="form-label">Adresse e-mail</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-envelope" aria-hidden="true"></i></span>
                        <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Mot de passe</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock" aria-hidden="true"></i></span>
                        <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required>
                    </div>
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="remember" name="remember" checked>
                    <label class="form-check-label" for="remember">Rester connecté sur cet appareil</label>
                </div>
                <button type="submit" class="btn btn-gradient w-100"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>Se connecter</button>
            </form>

            <p class="text-center mt-4 mb-0">
                <a href="{{ url('/') }}" class="small"><i class="bi bi-arrow-left" aria-hidden="true"></i> Retour au site</a>
            </p>
        </div>
    </main>
</body>
</html>
