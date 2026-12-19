@extends('layouts.site')

@php
    $cv = asset('resume/Fobs.pdf');
    $wa = 'https://wa.me/237690383299';
    // Brand marks from Simple Icons, inlined so CSS can colour them; no file means a text mark.
    $icon = function (string $slug) {
        $file = public_path("media/icons/{$slug}.svg");
        if (! is_file($file)) return '';
        return preg_replace(['/ role="img"/', '/<title>.*?<\/title>/'], [' aria-hidden="true" focusable="false"', ''], file_get_contents($file));
    };
    $stack = [['PHP', 'php'], ['JavaScript', 'javascript'], ['Dart', 'dart'], ['HTML5', 'html5'], ['CSS3', 'css'], ['Laravel', 'laravel'], ['React', 'react'], ['Tailwind', 'tailwindcss'], ['Bootstrap', 'bootstrap'], ['Flutter', 'flutter'], ['Android', 'android'], ['MySQL', 'mysql'], ['Firebase', 'firebase'], ['Supabase', 'supabase'], ['Git', 'git']];
    [$hero, $about, $roles, $skills, $services, $degrees, $contact] = [$t['hero'], $t['about'], $t['roles'], $t['skills'], $t['services'], $t['degrees'], $t['contact']];
@endphp

@section('content')
{{-- 0. ACCUEIL --}}
<section class="section active" id="accueil" data-slide aria-labelledby="home-title">
  <div class="section-content home-content">
    <p class="home-pre">{!! $hero['pre'] !!}</p>
    <div class="glitch-wrap" data-text="BOREIL FOBASSO">
      <h1 class="home-name" id="home-title">Boreil Fobasso</h1>
    </div>
    <p class="home-role">{!! $hero['role'] !!}</p>
    <p class="home-type"><span class="prompt">fobs@dev:~$</span> stack <span data-type='["Laravel","React","Flutter","React Native","MySQL","Firebase"]'>Laravel</span><span class="caret" aria-hidden="true"></span></p>
    <div class="home-cta">
      <a class="btn-glow" href="#parcours" data-go="2" data-magnetic>{{ $hero['cta_path'] }}</a>
      <a class="btn-outline-glow" href="#contact" data-go="6" data-magnetic>{{ $hero['cta_contact'] }}</a>
    </div>
    <div class="scroll-indicator" aria-hidden="true"><div class="scroll-line"></div>{{ $hero['scroll'] }}</div>
  </div>
</section>

{{-- 1. PROFIL --}}
<section class="section" id="profil" data-slide aria-labelledby="about-title">
  <div class="section-content">
    <div class="about-grid">
      <div class="about-img-wrap" data-tilt>
        <div class="about-img-frame">
          <img src="{{ asset('media/img/fobasso-600.webp') }}" srcset="{{ asset('media/img/fobasso-600.webp') }} 600w, {{ asset('media/img/fobasso-1100.webp') }} 1100w" sizes="(max-width: 991px) 78vw, 320px" width="600" height="783" alt="{{ $about['photo'] }}" loading="lazy" decoding="async">
        </div>
        <div class="about-img-deco" aria-hidden="true"></div>
        <div class="about-badge"><b>{{ $about['badge'][0] }}</b><span>{{ $about['badge'][1] }}</span></div>
      </div>
      <div data-stagger>
        <p class="section-label">{{ $about['label'] }}</p>
        <h2 class="about-title" id="about-title">{!! $about['title'] !!}</h2>
        <p class="about-desc">{{ $about['desc'] }}</p>
        <dl class="about-facts">
          @foreach ($about['facts'] as [$dt, $dd])
            <div><dt>{{ $dt }}</dt><dd>{{ $dd }}</dd></div>
          @endforeach
        </dl>
        <ul class="skill-pills" aria-label="{{ $about['pills'] }}">
          @foreach (['Laravel', 'PHP', 'React.js', 'JavaScript', 'Flutter', 'React Native', 'MySQL', 'Firebase', 'Tailwind CSS', 'Git'] as $tech)
            <li class="skill-pill">{{ $tech }}</li>
          @endforeach
        </ul>
      </div>
    </div>
  </div>
</section>

{{-- 2. PARCOURS --}}
<section class="section" id="parcours" data-slide aria-labelledby="roles-title">
  <div class="section-content wrap">
    <p class="section-label">{{ $roles['label'] }}</p>
    <h2 class="section-title" id="roles-title">{!! $roles['title'] !!}</h2>
    <div class="roles" data-stagger>
      @foreach ($roles['items'] as $r)
        <button class="role-card @if (! empty($r['current'])) role-card--now @endif" type="button" data-card data-tilt
          data-title="{{ $r['name'] }}" data-org="{{ $r['org'] }}" data-desc="{{ $r['desc'] }}"
          data-points="{{ json_encode($r['points'], JSON_UNESCAPED_UNICODE) }}" data-tags="{{ json_encode($r['tags'], JSON_UNESCAPED_UNICODE) }}">
          <span class="role-top">
            <span class="role-icon"><i class="bi {{ $r['icon'] }}" aria-hidden="true"></i></span>
            <span class="role-org">@if (! empty($r['current']))<span class="role-now">{{ $roles['now'] }}</span>@endif{{ $r['org'] }}</span>
          </span>
          <span class="role-name">{{ $r['name'] }}</span>
          <span class="role-line">{{ $r['line'] }}</span>
          <span class="role-more"><i class="bi bi-plus-circle" aria-hidden="true"></i><span>{{ $roles['more'] }}</span></span>
        </button>
      @endforeach
    </div>
  </div>
</section>

{{-- 3. COMPÉTENCES --}}
<section class="section" id="competences" data-slide aria-labelledby="skills-title">
  <div class="section-content wrap">
    <p class="section-label">{{ $skills['label'] }}</p>
    <h2 class="section-title" id="skills-title">{!! $skills['title'] !!}</h2>
    <div class="skills-grid">
      <div>
        <div class="stats-grid" data-stagger>
          @foreach ($skills['stats'] as [$n, $suffix, $label])
            <div class="stat-card"><div class="stat-num"><span data-count-to="{{ $n }}">{{ $n }}</span>{{ $suffix }}</div><div class="stat-label">{{ $label }}</div></div>
          @endforeach
        </div>
        <div class="skills-bars">
          @foreach ($skills['bars'] as [$label, $pct])
            <div class="skill-bar-wrap">
              <div class="skill-bar-label"><span>{{ $label }}</span><span>{{ $pct }}%</span></div>
              <div class="skill-bar-track" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="{{ $label }}"><div class="skill-bar-fill" style="--w: {{ $pct / 100 }}" data-bar></div></div>
            </div>
          @endforeach
        </div>
      </div>
      <ul class="stack" aria-label="{{ $skills['stack'] }}" data-stagger>
        @foreach ($stack as [$label, $slug])
          <li class="tech">{!! $icon($slug) ?: '<span class="tech-mark" aria-hidden="true">'.e(mb_substr($label, 0, 2)).'</span>' !!}<span>{{ $label }}</span></li>
        @endforeach
      </ul>
    </div>
  </div>
</section>

{{-- 4. SERVICES --}}
<section class="section" id="services" data-slide aria-labelledby="services-title">
  <div class="section-content wrap">
    <p class="section-label">{{ $services['label'] }}</p>
    <h2 class="section-title" id="services-title">{!! $services['title'] !!}</h2>
    <div class="services-grid" data-stagger>
      @foreach ($services['items'] as [$ic, $name, $desc])
        <div class="service-card" data-tilt>
          <div class="service-icon"><i class="bi {{ $ic }}" aria-hidden="true"></i></div>
          <h3 class="service-name">{{ $name }}</h3>
          <p class="service-desc">{{ $desc }}</p>
        </div>
      @endforeach
    </div>
  </div>
</section>

{{-- 5. DIPLÔMES --}}
<section class="section" id="diplomes" data-slide aria-labelledby="degrees-title">
  <div class="section-content wrap wrap--wide">
    <p class="section-label">{{ $degrees['label'] }}</p>
    <h2 class="section-title" id="degrees-title">{!! $degrees['title'] !!}</h2>
    <ol class="degrees" data-degrees data-stagger>
      @foreach ($degrees['items'] as [$year, $name, $where, $kind])
        <li class="degree">
          <span class="degree-kind">{{ $kind }}</span>
          <span class="degree-year">{{ $year }}</span>
          <h3 class="degree-name">{{ $name }}</h3>
          <span class="degree-where">{{ $where }}</span>
        </li>
      @endforeach
    </ol>
    <div class="degrees-foot">
      <p>{{ $degrees['foot'] }}</p>
      <a class="btn-glow" href="{{ $cv }}" download data-magnetic><i class="bi bi-download" aria-hidden="true"></i> {{ $degrees['cv'] }}</a>
    </div>
  </div>
</section>

{{-- 6. CONTACT --}}
<section class="section" id="contact" data-slide aria-labelledby="contact-title">
  <div class="section-content contact-wrap">
    <p class="section-label">{{ $contact['label'] }}</p>
    <h2 class="section-title" id="contact-title">{!! $contact['title'] !!}</h2>
    <p class="contact-sub">{{ $contact['sub'] }}</p>
    <a class="contact-email" href="mailto:contact@fobs.dev">contact@fobs.dev</a>
    <p class="contact-lines">
      <span>{{ $contact['phone'] }} <a href="tel:+237690383299">+237 690 383 299</a></span>
      <span><a href="{{ $wa }}" rel="noopener">{{ $contact['wa'] }}</a></span>
    </p>
    <form class="contact-form" method="post" action="{{ route('contact.store') }}" data-contact data-msgs='@json($contact['msgs'])' novalidate>
      @csrf
      @php $f = $contact['fields']; @endphp
      <div class="cf-row">
        <label class="visually-hidden" for="c-name">{{ $f['name'][0] }}</label>
        <input class="cf-field" id="c-name" name="name" type="text" placeholder="{{ $f['name'][1] }}" autocomplete="name" required maxlength="255" value="{{ old('name') }}">
        <label class="visually-hidden" for="c-email">{{ $f['email'][0] }}</label>
        <input class="cf-field" id="c-email" name="email" type="email" placeholder="{{ $f['email'][1] }}" autocomplete="email" inputmode="email" required maxlength="255" value="{{ old('email') }}">
      </div>
      <label class="visually-hidden" for="c-subject">{{ $f['subject'][0] }}</label>
      <input class="cf-field" id="c-subject" name="subject" type="text" placeholder="{{ $f['subject'][1] }}" required maxlength="255" value="{{ old('subject') }}">
      <label class="visually-hidden" for="c-message">{{ $f['message'][0] }}</label>
      <textarea class="cf-field" id="c-message" name="message" placeholder="{{ $f['message'][1] }}" required maxlength="5000">{{ old('message') }}</textarea>
      <div class="cf-foot">
        <button class="btn-glow" type="submit" data-magnetic>{{ $contact['send'] }} <i class="bi bi-send-fill" aria-hidden="true"></i></button>
        <p class="cf-status" role="status" data-status @if (session('success')) data-state="ok" @elseif ($errors->any()) data-state="error" @endif>@if (session('success')){{ $contact['msgs']['sent'] }}@elseif ($errors->any()){{ $contact['msgs']['form'] }}@endif</p>
      </div>
    </form>
    <div class="socials">
      <a href="https://github.com/BoreilFobs" class="social-btn" rel="noopener" aria-label="GitHub"><i class="bi bi-github" aria-hidden="true"></i></a>
      <a href="https://www.linkedin.com/in/boreil-fobs-0206b0307/" class="social-btn" rel="noopener" aria-label="LinkedIn"><i class="bi bi-linkedin" aria-hidden="true"></i></a>
      <a href="{{ $wa }}" class="social-btn" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp" aria-hidden="true"></i></a>
      <a href="https://x.com/BoreilFobs" class="social-btn" rel="noopener" aria-label="X"><i class="bi bi-twitter-x" aria-hidden="true"></i></a>
      <a href="https://www.instagram.com/fobsdev/" class="social-btn" rel="noopener" aria-label="Instagram"><i class="bi bi-instagram" aria-hidden="true"></i></a>
    </div>
    <p class="foot-note">© {{ date('Y') }} {{ $contact['foot'] }}</p>
  </div>
</section>
@endsection
