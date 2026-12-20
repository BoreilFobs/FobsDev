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
    // The stack as the CV groups it.
    $stack = [
        'lang' => [['PHP', 'php'], ['JavaScript', 'javascript'], ['Dart', 'dart'], ['Java', 'openjdk'], ['C', 'c'], ['HTML5', 'html5'], ['CSS3', 'css']],
        'fw' => [['Laravel', 'laravel'], ['React', 'react'], ['Tailwind', 'tailwindcss'], ['Bootstrap', 'bootstrap']],
        'mobile' => [['Flutter', 'flutter'], ['React Native', 'react'], ['Expo', 'expo'], ['Android', 'android']],
        'tools' => [['MySQL', 'mysql'], ['Firebase', 'firebase'], ['Supabase', 'supabase'], ['Git', 'git'], ['GitHub', 'github'], ['Composer', 'composer'], ['npm', 'npm'], ['Postman', 'postman']],
    ];
    [$hero, $about, $roles, $skills, $services, $degrees, $contact] = [$t['hero'], $t['about'], $t['roles'], $t['skills'], $t['services'], $t['degrees'], $t['contact']];
@endphp

@section('content')
{{-- 0. ACCUEIL --}}
<section class="section active" id="accueil" data-slide aria-labelledby="home-title">
  <div class="section-content home-content">
    <h1 class="home-name" id="home-title"><span class="line"><span>Boreil</span></span> <span class="line"><span>Fobasso</span></span></h1>
    <p class="home-role">{{ $hero['role'] }}</p>
    <div class="home-cta">
      <a class="btn-main" href="#parcours" data-go="2" data-magnetic>{{ $hero['cta_path'] }}</a>
      <a class="btn-line" href="#contact" data-go="6" data-magnetic>{{ $hero['cta_contact'] }}</a>
    </div>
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
        <h2 class="section-title" id="about-title">{{ $about['title'] }}</h2>
        <p class="about-desc">{{ $about['desc'] }}</p>
        <dl class="about-facts">
          @foreach ($about['facts'] as [$dt, $dd])
            <div><dt>{{ $dt }}</dt><dd>{{ $dd }}</dd></div>
          @endforeach
        </dl>
      </div>
    </div>
  </div>
</section>

{{-- 2. PARCOURS --}}
<section class="section" id="parcours" data-slide aria-labelledby="roles-title">
  <div class="section-content wrap">
    <h2 class="section-title" id="roles-title">{{ $roles['title'] }}</h2>
    <div class="roles" data-stagger>
      @foreach ($roles['items'] as $r)
        <button class="role-card @if (! empty($r['current'])) role-card--now @endif" type="button" data-card
          data-title="{{ $r['name'] }}" data-org="{{ $r['org'] }}" data-desc="{{ $r['desc'] }}"
          data-points="{{ json_encode($r['points'], JSON_UNESCAPED_UNICODE) }}" data-tags="{{ json_encode($r['tags'], JSON_UNESCAPED_UNICODE) }}">
          @if (! empty($r['current']))<span class="role-now">{{ $roles['now'] }}</span>@endif
          <span class="role-org">{{ $r['org'] }}</span>
          <span class="role-name">{{ $r['name'] }}</span>
          <span class="role-line">{{ $r['line'] }}</span>
          <span class="role-more"><i class="bi bi-plus-lg" aria-hidden="true"></i><span>{{ $roles['more'] }}</span></span>
        </button>
      @endforeach
    </div>
  </div>
</section>

{{-- 3. COMPÉTENCES --}}
<section class="section" id="competences" data-slide aria-labelledby="skills-title">
  <div class="section-content wrap">
    <h2 class="section-title" id="skills-title">{{ $skills['title'] }}</h2>
    <div class="stack-groups" data-stagger>
      @foreach ($stack as $key => $items)
        <div class="stack-group">
          <h3 class="stack-title" id="stack-{{ $key }}">{{ $skills['groups'][$key] }}</h3>
          <ul class="stack" aria-labelledby="stack-{{ $key }}">
            @foreach ($items as [$label, $slug])
              <li class="tech">{!! $icon($slug) ?: '<span class="tech-mark" aria-hidden="true">'.e(mb_substr($label, 0, 2)).'</span>' !!}<span>{{ $label }}</span></li>
            @endforeach
          </ul>
        </div>
      @endforeach
    </div>
  </div>
</section>

{{-- 4. SERVICES --}}
<section class="section" id="services" data-slide aria-labelledby="services-title">
  <div class="section-content wrap">
    <h2 class="section-title" id="services-title">{{ $services['title'] }}</h2>
    <ul class="services" data-stagger>
      @foreach ($services['items'] as [$ic, $name, $desc])
        <li class="service">
          <i class="bi {{ $ic }}" aria-hidden="true"></i>
          <h3 class="service-name">{{ $name }}</h3>
          <p class="service-desc">{{ $desc }}</p>
        </li>
      @endforeach
    </ul>
  </div>
</section>

{{-- 5. DIPLÔMES --}}
<section class="section" id="diplomes" data-slide aria-labelledby="degrees-title">
  <div class="section-content wrap wrap--wide">
    <h2 class="section-title" id="degrees-title">{{ $degrees['title'] }}</h2>
    <ol class="degrees" data-degrees data-stagger>
      @foreach ($degrees['items'] as [$year, $name, $where, $kind])
        <li class="degree">
          <span class="degree-year">{{ $year }}</span>
          <h3 class="degree-name">{{ $name }}</h3>
          <span class="degree-where">{{ $where }}</span>
          <span class="degree-kind">{{ $kind }}</span>
        </li>
      @endforeach
    </ol>
    <div class="degrees-foot">
      <p>{{ $degrees['foot'] }}</p>
      <a class="btn-main" href="{{ $cv }}" download data-magnetic><i class="bi bi-download" aria-hidden="true"></i> {{ $degrees['cv'] }}</a>
    </div>
  </div>
</section>

{{-- 6. CONTACT --}}
<section class="section" id="contact" data-slide aria-labelledby="contact-title">
  <div class="section-content contact-wrap">
    <h2 class="section-title" id="contact-title">{{ $contact['title'] }}</h2>
    <p class="contact-sub">{{ $contact['sub'] }}</p>
    <div class="contact-reach">
      <a class="contact-email" href="mailto:contact@fobs.dev">contact@fobs.dev</a>
      <span class="contact-quick">
        <a class="quick-btn" href="tel:+237690383299" aria-label="{{ $contact['call'] }}" title="{{ $contact['call'] }}" data-magnetic><i class="bi bi-telephone-fill" aria-hidden="true"></i></a>
        <a class="quick-btn" href="{{ $wa }}" rel="noopener" aria-label="{{ $contact['wa'] }}" title="{{ $contact['wa'] }}" data-magnetic><i class="bi bi-whatsapp" aria-hidden="true"></i></a>
      </span>
    </div>
    <form class="contact-form" method="post" action="{{ route('contact.store') }}" data-contact data-msgs='@json($contact['msgs'])' novalidate>
      @csrf
      {{-- spam traps: a field people never see, and the time the form was shown --}}
      <div class="visually-hidden" aria-hidden="true">
        <label for="c-website">Site web</label>
        <input id="c-website" name="website" type="text" tabindex="-1" autocomplete="off">
      </div>
      <input type="hidden" name="t" value="{{ encrypt((string) time(), false) }}">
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
        <button class="btn-main" type="submit" data-magnetic>{{ $contact['send'] }} <i class="bi bi-send" aria-hidden="true"></i></button>
        <p class="cf-status" role="status" data-status @if (session('success')) data-state="ok" @elseif ($errors->any()) data-state="error" @endif>@if (session('success')){{ $contact['msgs']['sent'] }}@elseif ($errors->any()){{ $contact['msgs']['form'] }}@endif</p>
      </div>
    </form>
    <div class="socials">
      <a href="https://github.com/BoreilFobs" class="social-btn" rel="noopener" aria-label="GitHub"><i class="bi bi-github" aria-hidden="true"></i></a>
      <a href="https://www.linkedin.com/in/boreil-fobs-0206b0307/" class="social-btn" rel="noopener" aria-label="LinkedIn"><i class="bi bi-linkedin" aria-hidden="true"></i></a>
      <a href="https://x.com/BoreilFobs" class="social-btn" rel="noopener" aria-label="X"><i class="bi bi-twitter-x" aria-hidden="true"></i></a>
      <a href="https://www.instagram.com/fobsdev/" class="social-btn" rel="noopener" aria-label="Instagram"><i class="bi bi-instagram" aria-hidden="true"></i></a>
    </div>
    <p class="foot-note"><span>{{ $contact['phone'] }} : <a href="tel:+237690383299">+237 690 383 299</a></span><span>© {{ date('Y') }} {{ $contact['foot'] }}</span></p>
  </div>
</section>
@endsection
