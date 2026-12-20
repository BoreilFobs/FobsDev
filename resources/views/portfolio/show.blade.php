@extends('layouts.page')
@section('title', $portfolioItem->title)
@section('description', \Illuminate\Support\Str::limit($portfolioItem->overview ?: $portfolioItem->description ?: $portfolioItem->title, 155))
@section('page-class', 'page--wide')

@php
    $p = $portfolioItem;
    $images = $p->gallery_images ?: array_filter([$p->main_image]);
    $facts = array_filter(['Catégorie' => $p->category, 'Client' => $p->client, 'Date' => $p->project_date]);
@endphp

@section('content')
<h1 class="page-title">{{ $p->title }}</h1>
@if ($facts || $p->project_url_external)
  <div class="proj-head">
    @if ($facts)
      <dl class="proj-facts">
        @foreach ($facts as $dt => $dd)<div><dt>{{ $dt }}</dt><dd>{{ $dd }}</dd></div>@endforeach
      </dl>
    @endif
    @if ($p->project_url_external)
      <a class="btn-line" href="{{ $p->project_url_external }}" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> {{ $p->project_url_external_text ?: 'Voir le site' }}</a>
    @endif
  </div>
@endif

@if ($images)
  <ul class="proj-gallery" aria-label="Captures">
    @foreach ($images as $i => $img)
      <li><img src="{{ asset($img) }}" alt="{{ $p->title }}, capture {{ $i + 1 }}" @if ($i > 0) loading="lazy" @endif decoding="async"></li>
    @endforeach
  </ul>
@endif

@if ($p->overview || $p->overview_additional)
  <div class="proj-text">
    @if ($p->overview)<p>{{ $p->overview }}</p>@endif
    @if ($p->overview_additional)<p>{{ $p->overview_additional }}</p>@endif
  </div>
@endif

@if (! empty($p->features))
  <h2 class="proj-h2">Fonctionnalités</h2>
  <ul class="services">
    @foreach ($p->features as $f)
      <li class="service">
        <i class="bi {{ $f['icon'] ?? 'bi-check2' }}" aria-hidden="true"></i>
        <h3 class="service-name">{{ $f['title'] ?? '' }}</h3>
        @if (! empty($f['description']))<p class="service-desc">{{ $f['description'] }}</p>@endif
      </li>
    @endforeach
  </ul>
@endif

@if (! empty($p->technologies))
  <h2 class="proj-h2">Technologies</h2>
  <ul class="stack">
    @foreach ($p->technologies as $tech)<li class="tech">{{ $tech }}</li>@endforeach
  </ul>
@endif
@endsection
