@extends('dashboard.layout')

@php
    $editing = $project->exists;
    $field = fn ($name, $base = 'form-control') => $errors->has($name) ? "$base is-invalid" : $base;
    $v = fn ($name) => old($name, $project->{$name} instanceof Carbon\CarbonInterface ? $project->{$name}->toDateString() : $project->{$name});
@endphp

@section('title', $editing ? 'Modifier '.$project->title : 'Nouveau projet')
@section('page-title', 'Projets')

@section('content')
    <x-admin.page-head :title="$editing ? 'Modifier le projet' : 'Nouveau projet'" :subtitle="$project->lead_id || $project->quote_id ? 'Rempli à partir du '.($project->quote_id ? 'devis' : 'prospect').'. Vérifiez le prix et les dates.' : null" :back="$editing ? route('dashboard.projects.show', $project) : route('dashboard.projects.index')" />

    <form action="{{ $editing ? route('dashboard.projects.update', $project) : route('dashboard.projects.store') }}" method="POST">
        @csrf
        @if($editing) @method('PUT') @endif
        <input type="hidden" name="lead_id" value="{{ $v('lead_id') }}">
        <input type="hidden" name="quote_id" value="{{ $v('quote_id') }}">

        <div class="row g-3">
            <div class="col-12 col-xl-8 d-grid gap-3 align-content-start">
                <section class="card">
                    <div class="card-body row g-3">
                        <h3 class="form-section col-12"><i class="bi bi-briefcase" aria-hidden="true"></i>Le projet</h3>
                        <div class="col-12">
                            <label for="title" class="form-label">Nom du projet<span class="req">*</span></label>
                            <input class="{{ $field('title') }}" id="title" name="title" value="{{ $v('title') }}" required maxlength="255" placeholder="Site vitrine de la boulangerie Akwa">
                            @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="amount" class="form-label">Prix convenu, en {{ App\Models\Setting::get('currency', 'FCFA') }}</label>
                            <input class="{{ $field('amount') }}" type="number" id="amount" name="amount" value="{{ $v('amount') ?? 0 }}" min="0" step="any" inputmode="decimal">
                            @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="status" class="form-label">Statut</label>
                            <select class="form-select" id="status" name="status">
                                @foreach(App\Models\Project::STATUSES as $value => [$label])
                                    <option value="{{ $value }}" @selected($v('status') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="starts_on" class="form-label">Début</label>
                            <input class="{{ $field('starts_on') }}" type="date" id="starts_on" name="starts_on" value="{{ $v('starts_on') }}">
                        </div>
                        <div class="col-md-6">
                            <label for="due_on" class="form-label">Livraison prévue</label>
                            <input class="{{ $field('due_on') }}" type="date" id="due_on" name="due_on" value="{{ $v('due_on') }}">
                        </div>
                        <div class="col-12">
                            <label for="notes" class="form-label">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="4" placeholder="Ce qui est inclus, les accès, les conditions de paiement">{{ $v('notes') }}</textarea>
                        </div>
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4 d-grid gap-3 align-content-start">
                <section class="card">
                    <div class="card-body d-grid gap-3">
                        <h3 class="form-section"><i class="bi bi-person" aria-hidden="true"></i>Le client</h3>
                        <div>
                            <label for="client_name" class="form-label">Nom</label>
                            <input class="{{ $field('client_name') }}" id="client_name" name="client_name" value="{{ $v('client_name') }}" maxlength="255" aria-describedby="client-help">
                            <span class="form-text" id="client-help">Laissez vide pour un projet interne, par exemple une nouvelle version de FobsSMS.</span>
                            @error('client_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label for="client_phone" class="form-label">Téléphone</label>
                            <input class="{{ $field('client_phone') }}" type="tel" id="client_phone" name="client_phone" value="{{ $v('client_phone') }}" maxlength="50">
                        </div>
                        <div>
                            <label for="client_email" class="form-label">E-mail</label>
                            <input class="{{ $field('client_email') }}" type="email" id="client_email" name="client_email" value="{{ $v('client_email') }}" maxlength="255">
                            @error('client_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="form-actions mt-3">
            <a href="{{ $editing ? route('dashboard.projects.show', $project) : route('dashboard.projects.index') }}" class="btn btn-outline-secondary">Annuler</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>{{ $editing ? 'Enregistrer' : 'Créer le projet' }}</button>
        </div>
    </form>
@endsection
