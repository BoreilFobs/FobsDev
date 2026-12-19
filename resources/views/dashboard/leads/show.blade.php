@extends('dashboard.layout')

@section('title', $lead->company_name)
@section('page-title', 'Leads')

@php $category = App\Models\Lead::getCategories()[$lead->category] ?? $lead->category; @endphp

@section('content')
    <x-admin.page-head :title="$lead->company_name" :subtitle="$category" :back="route('dashboard.leads.index')">
        <x-slot:meta>
            <div class="chips mt-2">
                <span class="badge bg-{{ $lead->status_color }}">{{ $lead->status_label }}</span>
                <span class="badge bg-{{ $lead->priority_color }}">Priorité {{ mb_strtolower($lead->priority_label) }}</span>
                @if($lead->is_overdue)<span class="badge bg-danger">Relance en retard</span>@endif
            </div>
        </x-slot:meta>
        <x-slot:actions>
            <a href="{{ route('dashboard.leads.edit', $lead) }}" class="btn btn-gradient"><i class="bi bi-pencil" aria-hidden="true"></i>Modifier</a>
            <a href="{{ $lead->maps_link }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-geo-alt" aria-hidden="true"></i>Google Maps</a>
            @if($lead->website_url)
                <a href="{{ $lead->website_url }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-globe2" aria-hidden="true"></i>Site web</a>
            @endif
        </x-slot:actions>
    </x-admin.page-head>

    <div class="row g-3">
        <div class="col-12 col-lg-8 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-file-text" aria-hidden="true"></i>Description</h5></div>
                <div class="card-body"><p class="prose mb-0">{{ $lead->description }}</p></div>
            </section>

            @if($lead->notes)
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-sticky" aria-hidden="true"></i>Notes privées</h5></div>
                    <div class="card-body"><p class="prose mb-0">{{ $lead->notes }}</p></div>
                </section>
            @endif

            <section class="card">
                <div class="card-header">
                    <h5><i class="bi bi-map" aria-hidden="true"></i>Localisation</h5>
                    <a href="{{ $lead->maps_link }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">Ouvrir dans Google Maps</a>
                </div>
                @if($lead->maps_embed_url)
                    <iframe src="{{ $lead->maps_embed_url }}" class="maps-embed" title="Carte de {{ $lead->company_name }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
                @else
                    <x-admin.empty icon="geo-alt" text="Ce lien Google Maps est un lien court : ouvrez-le pour voir la carte." />
                @endif
            </section>
        </div>

        <div class="col-12 col-lg-4 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-lightning" aria-hidden="true"></i>Changer le statut</h5></div>
                <div class="card-body">
                    <form data-lead-status="{{ route('dashboard.leads.updateStatus', $lead) }}" class="d-flex gap-2">
                        <label for="quick_status" class="visually-hidden">Statut</label>
                        <select class="form-select" id="quick_status" name="status">
                            @foreach(App\Models\Lead::getStatuses() as $value => $label)
                                <option value="{{ $value }}" @selected($lead->status == $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-primary">OK</button>
                    </form>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-person" aria-hidden="true"></i>Contact</h5></div>
                <div class="card-body">
                    @if($lead->contact_person || $lead->contact_email || $lead->contact_phone)
                        <dl class="details">
                            @if($lead->contact_person)<dt>Nom</dt><dd>{{ $lead->contact_person }}</dd>@endif
                            @if($lead->contact_email)<dt>E-mail</dt><dd><a href="mailto:{{ $lead->contact_email }}">{{ $lead->contact_email }}</a></dd>@endif
                            @if($lead->contact_phone)<dt>Téléphone</dt><dd><a href="tel:{{ $lead->contact_phone }}">{{ $lead->contact_phone }}</a></dd>@endif
                        </dl>
                    @else
                        <p class="text-muted mb-0">Aucun contact enregistré. <a href="{{ route('dashboard.leads.edit', $lead) }}">En ajouter un</a></p>
                    @endif
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-calendar-event" aria-hidden="true"></i>Suivi</h5></div>
                <div class="card-body">
                    <dl class="details">
                        @if($lead->estimated_value)<dt>Valeur estimée</dt><dd>{{ number_format($lead->estimated_value, 0, ',', ' ') }} €</dd>@endif
                        <dt>Prochaine relance</dt>
                        <dd @class(['text-danger-emphasis' => $lead->is_overdue])>{{ $lead->next_follow_up_date?->format('d/m/Y') ?? 'Non prévue' }}</dd>
                        @if($lead->last_contact_date)<dt>Dernier contact</dt><dd>{{ $lead->last_contact_date->format('d/m/Y') }}</dd>@endif
                        @if($lead->website_url)<dt>Site web</dt><dd><a href="{{ $lead->website_url }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($lead->website_url, '/')) }}</a></dd>@endif
                        <dt>Créé le</dt><dd>{{ $lead->created_at->format('d/m/Y à H:i') }}</dd>
                        <dt>Modifié le</dt><dd>{{ $lead->updated_at->format('d/m/Y à H:i') }}</dd>
                    </dl>
                </div>
            </section>

            <form action="{{ route('dashboard.leads.destroy', $lead) }}" method="POST" data-confirm="Supprimer définitivement le lead {{ $lead->company_name }} ?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer le lead</button>
            </form>
        </div>
    </div>
@endsection
