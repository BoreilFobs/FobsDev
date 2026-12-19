@extends('dashboard.layout')

@section('title', 'Modifier '.$portfolioItem->title)
@section('page-title', 'Portfolio')

@section('content')
    <x-admin.page-head :title="$portfolioItem->title" subtitle="Modifier le projet" :back="route('dashboard.portfolio.index')">
        <x-slot:actions>
            <a href="{{ route('portfolio.show', $portfolioItem->slug) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>Voir sur le site</a>
        </x-slot:actions>
    </x-admin.page-head>
    @include('dashboard.portfolio._form')
@endsection
