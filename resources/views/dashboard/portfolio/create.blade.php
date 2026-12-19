@extends('dashboard.layout')

@section('title', 'Nouveau projet')
@section('page-title', 'Portfolio')

@section('content')
    <x-admin.page-head title="Nouveau projet" :back="route('dashboard.portfolio.index')" />
    @include('dashboard.portfolio._form', ['portfolioItem' => null])
@endsection
