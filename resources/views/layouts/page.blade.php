{{-- Inner pages (quote form, its confirmation, project pages): the homepage's look, without the deck. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title') · Boreil Fobasso</title>
  <meta name="description" content="@yield('description', 'Boreil Fobasso, développeur web et mobile : Laravel, React, Flutter.')">
  <meta name="author" content="Boreil Fobasso">
  <meta name="robots" content="@yield('robots', 'index, follow')">
  <link rel="canonical" href="{{ url()->current() }}">
  <meta property="og:locale" content="fr_FR">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="FobsDev">
  <meta property="og:title" content="@yield('title') · Boreil Fobasso">
  <meta property="og:description" content="@yield('description', 'Boreil Fobasso, développeur web et mobile : Laravel, React, Flutter.')">
  <meta property="og:url" content="{{ url()->current() }}">
  <meta property="og:image" content="{{ asset('media/brand/og-fr.jpg') }}">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="theme-color" content="#07100f">
  <link rel="icon" href="/favicon.ico" sizes="32x32">
  <link rel="icon" href="/favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="/apple-touch-icon.png">
  <link rel="preload" href="/fonts/bebas-neue-latin.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="/fonts/outfit-latin.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
  @vite(['resources/css/site.css'])
</head>
<body class="is-page">
  <a class="skip" href="#main">Aller au contenu</a>
  <div class="grid-bg" aria-hidden="true"></div>
  @include('partials.floaters')

  <header id="topbar">
    <a class="logo-text" href="{{ url('/') }}" aria-label="Boreil Fobasso, accueil">BF.</a>
    <div class="top-end">
      <a class="top-btn" href="{{ url('/') }}" aria-label="Accueil"><i class="bi bi-house" aria-hidden="true"></i><span>Accueil</span></a>
      <a class="top-btn top-btn--cv" href="{{ asset('resume/Fobs.pdf') }}" download aria-label="Télécharger le CV"><i class="bi bi-download" aria-hidden="true"></i><span>CV</span></a>
    </div>
  </header>

  <main id="main" class="page @yield('page-class')">
    @yield('content')
  </main>

  <footer class="page-foot">
    <p><a href="mailto:contact@fobs.dev">contact@fobs.dev</a> <a href="tel:+237690383299">+237 690 383 299</a> <a href="https://wa.me/237690383299" rel="noopener">WhatsApp</a></p>
    <p>© {{ date('Y') }} Boreil Fobasso, FobsDev</p>
  </footer>
</body>
</html>
