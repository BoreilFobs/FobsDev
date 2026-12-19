@extends('dashboard.layout')

@section('title', 'Nouveau lead')
@section('page-title', 'Leads')

@section('content')
    <x-admin.page-head title="Nouveau lead" :back="route('dashboard.leads.index')" />
    @include('dashboard.leads._form', ['lead' => null])
@endsection
