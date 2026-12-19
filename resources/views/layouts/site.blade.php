@php
    $ui = $t['ui'];
    $other = $lang === 'fr' ? 'en' : 'fr';
    $here = $lang === 'fr' ? url('/') : url('/en');
    $there = $lang === 'fr' ? url('/en') : url('/');
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" data-alt="{{ $there }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  {{-- Language: a first visit follows the device (French for fr-*, English otherwise) until the visitor
       picks one with the FR/EN switch; the choice is kept, and bots are never redirected. --}}
  <script>
    (function (r) {
      try {
        var alt = r.getAttribute('data-alt');
        if (alt && !localStorage.getItem('fobs-lang') && !/bot|crawl|spider|slurp|lighthouse|headless|preview/i.test(navigator.userAgent)) {
          var l = ((navigator.languages && navigator.languages[0]) || navigator.language || '').toLowerCase();
          if ((l.indexOf('fr') === 0 ? 'fr' : 'en') !== r.lang) { location.replace(alt + location.hash); return; }
        }
        document.addEventListener('click', function (e) {
          var a = e.target.closest && e.target.closest('[data-lang-pick]');
          if (a) localStorage.setItem('fobs-lang', a.getAttribute('data-lang-pick'));
        });
      } catch (e) {}
      r.classList.add('js');
      var reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
      if (!reduce && matchMedia('(min-width: 992px) and (min-height: 620px)').matches) r.classList.add('deck');
      if (matchMedia('(hover: hover) and (pointer: fine)').matches) r.classList.add('fine');
      if (!reduce) { try { if (!sessionStorage.getItem('fobs-boot')) r.classList.add('boot-on'); } catch (e) {} }
    })(document.documentElement);
  </script>
  <title>{{ $t['meta']['title'] }}</title>
  <meta name="description" content="{{ $t['meta']['description'] }}">
  <meta name="author" content="Boreil Fobasso">
  <meta name="robots" content="index, follow, max-image-preview:large">
  <link rel="canonical" href="{{ $here }}">
  <link rel="alternate" hreflang="fr" href="{{ url('/') }}">
  <link rel="alternate" hreflang="en" href="{{ url('/en') }}">
  <link rel="alternate" hreflang="x-default" href="{{ url('/') }}">
  <meta property="og:locale" content="{{ $t['meta']['locale'] }}">
  <meta property="og:type" content="profile">
  <meta property="og:site_name" content="FobsDev">
  <meta property="og:title" content="{{ $t['meta']['title'] }}">
  <meta property="og:description" content="{{ $t['meta']['og'] }}">
  <meta property="og:url" content="{{ $here }}">
  <meta property="og:image" content="{{ asset('media/brand/og-'.$lang.'.jpg') }}">
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="{{ $t['meta']['title'] }}">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:creator" content="@BoreilFobs">
  <meta name="twitter:title" content="{{ $t['meta']['title'] }}">
  <meta name="twitter:description" content="{{ $t['meta']['og'] }}">
  <meta name="twitter:image" content="{{ asset('media/brand/og-'.$lang.'.jpg') }}">
  <meta name="theme-color" content="#07100f">
  <link rel="icon" href="/favicon.ico" sizes="32x32">
  <link rel="icon" href="/favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="/apple-touch-icon.png">
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "Person",
    "name": "Boreil Fobasso",
    "url": "{{ $here }}",
    "image": "{{ asset('media/img/fobasso-1100.webp') }}",
    "jobTitle": "{{ $lang === 'fr' ? 'Développeur web et mobile' : 'Web and mobile developer' }}",
    "knowsAbout": ["Laravel", "PHP", "React", "JavaScript", "Flutter", "React Native", "MySQL", "Firebase"],
    "knowsLanguage": ["fr", "en"],
    "worksFor": { "@type": "Organization", "name": "AEDS Corporation" },
    "alumniOf": [{ "@type": "EducationalOrganization", "name": "Institut Supérieur Azimut" }, { "@type": "EducationalOrganization", "name": "GBHS Yaoundé" }],
    "email": "contact@fobs.dev",
    "telephone": "+237 690 383 299",
    "sameAs": ["https://www.linkedin.com/in/boreil-fobs-0206b0307/", "https://github.com/BoreilFobs", "https://x.com/BoreilFobs", "https://www.instagram.com/fobsdev/"]
  }
  </script>
  <link rel="preload" href="/fonts/bebas-neue-latin.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="/fonts/outfit-latin.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
  @vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body>
  <a class="skip" href="#main">{{ $ui['skip'] }}</a>

  <div class="boot" aria-hidden="true" data-boot>
    <div class="boot-lines">
      @foreach ($ui['boot'] as $line)<p>{!! $line !!}</p>@endforeach
      <div class="boot-bar"><i data-boot-bar></i></div>
    </div>
  </div>

  <div id="cursor" aria-hidden="true"></div>
  <div id="cursor-ring" aria-hidden="true"></div>
  <div class="orbs" aria-hidden="true"><div class="orb orb-1"></div><div class="orb orb-2"></div><div class="orb orb-3"></div></div>
  <div class="grid-bg" aria-hidden="true"></div>
  <div class="grid-glow" aria-hidden="true"></div>

  <header id="topbar">
    <a class="logo-text" href="#accueil" data-go="0" aria-label="{{ $ui['home'] }}">BF.</a>
    <div class="top-end">
      <a class="top-btn" href="{{ $there }}" hreflang="{{ $other }}" lang="{{ $other }}" data-lang-pick="{{ $other }}" aria-label="{{ $ui['switch_aria'] }}"><i class="bi bi-translate" aria-hidden="true"></i>{{ $ui['switch'] }}</a>
      <button class="top-btn" type="button" aria-pressed="true" data-sound data-on="{{ $ui['sound_on'] }}" data-off="{{ $ui['sound_off'] }}" aria-label="{{ $ui['sound_on'] }}">
        <i class="bi bi-volume-up" aria-hidden="true"></i><i class="bi bi-volume-mute" aria-hidden="true"></i><span>{{ $ui['sound'] }}</span>
      </button>
      <a class="top-btn top-btn--cv" href="{{ asset('resume/Fobs.pdf') }}" download aria-label="{{ $ui['cv_aria'] }}"><i class="bi bi-download" aria-hidden="true"></i><span>{{ $ui['cv'] }}</span></a>
    </div>
  </header>

  <nav id="main-nav" aria-label="{{ $ui['sections'] }}">
    @foreach ($ui['slides'] as $i => $label)
      <button class="nav-dot @if ($i === 0) active @endif" type="button" data-go="{{ $i }}" data-label="{{ $label }}" aria-label="{{ $label }}"></button>
    @endforeach
  </nav>

  <div class="deck-meta" aria-hidden="true">
    <span class="deck-count"><b data-count>01</b> / {{ str_pad(count($ui['slides']), 2, '0', STR_PAD_LEFT) }}</span>
    <span class="deck-bar"><i data-bar></i></span>
    <span class="deck-hint">{{ $ui['hint'][0] }} <kbd>↓</kbd> {{ $ui['hint'][1] }}</span>
  </div>

  <main id="main">
    @yield('content')
  </main>

  <div id="role-modal" role="dialog" aria-modal="true" aria-labelledby="modal-title" data-modal>
    <div class="modal-backdrop-blur" data-modal-close></div>
    <div class="modal-box">
      <div class="modal-head">
        <button class="modal-close-btn" type="button" data-modal-close aria-label="{{ $ui['close'] }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        <div class="modal-tags-row" data-modal-tags></div>
        <h2 class="modal-title" id="modal-title" data-modal-title></h2>
        <p class="modal-org" data-modal-org></p>
      </div>
      <div class="modal-body-wrap">
        <p class="modal-desc" data-modal-desc></p>
        <ul class="modal-points" data-modal-points></ul>
      </div>
    </div>
  </div>
</body>
</html>
