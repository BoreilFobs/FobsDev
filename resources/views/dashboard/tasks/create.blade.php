@extends('dashboard.layout')

@section('title', 'Nouvelle tâche')
@section('page-title', 'Tâches')

@section('content')
    <x-admin.page-head title="Nouvelle tâche" subtitle="Décrivez le travail comme un ticket de sprint. Seul le titre est obligatoire." :back="url()->previous() !== url()->current() ? url()->previous() : route('dashboard.tasks.index')" />

    <form action="{{ route('dashboard.tasks.store') }}" method="POST">
        @csrf
        <input type="hidden" name="detailed" value="1">
        <div class="row g-3">
            <div class="col-12 col-xl-8 d-grid gap-3 align-content-start">
                <section class="card">@include('dashboard.tasks.partials.form')</section>
            </div>
            <div class="col-12 col-xl-4 d-grid gap-3 align-content-start">
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-list-check" aria-hidden="true"></i>Sous-tâches</h5></div>
                    <div class="card-body">
                        <label for="new_items" class="form-label">Une par ligne</label>
                        <textarea class="form-control" id="new_items" name="new_items" rows="6" placeholder="Créer la table des paiements&#10;Brancher l’API Mobile Money&#10;Tester sur un vrai téléphone">{{ old('new_items') }}</textarea>
                        <span class="form-text">Elles se cochent ensuite une à une sur la page de la tâche.</span>
                    </div>
                </section>
            </div>
        </div>
        <div class="form-actions mt-3">
            <a href="{{ route('dashboard.tasks.index') }}" class="btn btn-outline-secondary">Annuler</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>Créer la tâche</button>
        </div>
    </form>
@endsection
