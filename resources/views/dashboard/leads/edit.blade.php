@extends('dashboard.layout')

@section('title', 'Modifier '.$lead->company_name)
@section('page-title', 'Prospects')

@section('content')
    <x-admin.page-head :title="$lead->company_name" subtitle="Modifier le lead" :back="route('dashboard.leads.show', $lead)" />
    @include('dashboard.leads._form')
@endsection
