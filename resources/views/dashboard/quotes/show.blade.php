@extends('dashboard.layout')

@section('title', 'Devis n° '.$quote->id)
@section('page-title', 'Devis')

@php
    $label = fn ($v) => ucfirst(str_replace('_', ' ', $v));
    $phone = preg_replace('/[^0-9]/', '', (string) $quote->phone);
    // competitors arrive as one free-text box, stored in an array
    $competitors = implode("\n", array_filter((array) $quote->competitors, fn ($c) => is_string($c) && trim($c) !== ''));
@endphp

@section('content')
    <x-admin.page-head :title="$quote->full_name" :subtitle="'Devis n° '.$quote->id.', reçu le '.$quote->created_at->format('d/m/Y à H:i')" :back="route('dashboard.quotes.index')">
        <x-slot:meta>
            <div class="chips mt-2">
                <span class="badge bg-{{ $quote->status_color }}">{{ $quote->status_label }}</span>
                <span class="badge bg-info">{{ $quote->project_type_label }}</span>
            </div>
        </x-slot:meta>
        <x-slot:actions>
            <a href="mailto:{{ $quote->email }}" class="btn btn-outline-primary"><i class="bi bi-envelope" aria-hidden="true"></i>E-mail</a>
            @if($phone)
                <a href="https://wa.me/{{ $phone }}" target="_blank" rel="noopener" class="btn btn-outline-success"><i class="bi bi-whatsapp" aria-hidden="true"></i>WhatsApp</a>
                <a href="tel:{{ $quote->phone }}" class="btn btn-outline-secondary"><i class="bi bi-telephone" aria-hidden="true"></i>Appeler</a>
            @endif
        </x-slot:actions>
    </x-admin.page-head>

    <div class="row g-3">
        <div class="col-12 col-lg-8 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-laptop" aria-hidden="true"></i>Le projet</h5></div>
                <div class="card-body">
                    <p class="prose mb-4">{{ $quote->project_description }}</p>
                    <dl class="details">
                        <dt>Type</dt><dd>{{ $quote->project_type_label }}</dd>
                        <dt>Budget</dt><dd class="fw-semibold">{{ number_format($quote->budget_range, 0, ',', ' ') }} €</dd>
                        <dt>Délai souhaité</dt><dd>{{ $quote->deadline_label }}</dd>
                        <dt>Nombre de pages</dt><dd>{{ $quote->number_of_pages ?? 'Non précisé' }}</dd>
                        @if($quote->has_existing_site)
                            <dt>Site actuel</dt>
                            <dd>@if($quote->existing_site_url)<a href="{{ $quote->existing_site_url }}" target="_blank" rel="noopener">{{ $quote->existing_site_url }}</a>@else Oui, sans adresse donnée @endif</dd>
                        @endif
                        @if($quote->need_content_writing || $quote->need_logo_design || $quote->need_hosting)
                            <dt>Services en plus</dt>
                            <dd class="chips">
                                @if($quote->need_content_writing)<span class="badge bg-primary">Rédaction des contenus</span>@endif
                                @if($quote->need_logo_design)<span class="badge bg-primary">Création du logo</span>@endif
                                @if($quote->need_hosting)<span class="badge bg-primary">Hébergement</span>@endif
                            </dd>
                        @endif
                    </dl>
                </div>
            </section>

            @if(! empty($quote->features))
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-ui-checks" aria-hidden="true"></i>Fonctionnalités souhaitées</h5></div>
                    <div class="card-body chips">
                        @foreach($quote->features as $feature)<span class="badge bg-success">{{ $label($feature) }}</span>@endforeach
                    </div>
                </section>
            @endif

            @if($quote->design_preferences || $quote->color_preferences || $quote->reference_sites || ! empty($quote->preferred_technologies) || $competitors)
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-palette" aria-hidden="true"></i>Goûts et références</h5></div>
                    <div class="card-body">
                        <dl class="details">
                            @if($quote->design_preferences)<dt>Style</dt><dd>{{ $quote->design_preferences }}</dd>@endif
                            @if($quote->color_preferences)<dt>Couleurs</dt><dd>{{ $quote->color_preferences }}</dd>@endif
                            @if($quote->reference_sites)<dt>Sites de référence</dt><dd class="prose">{{ $quote->reference_sites }}</dd>@endif
                            @if(! empty($quote->preferred_technologies))
                                <dt>Technologies</dt>
                                <dd class="chips">@foreach($quote->preferred_technologies as $tech)<span class="badge bg-secondary">{{ $tech }}</span>@endforeach</dd>
                            @endif
                            @if($competitors)<dt>Concurrents</dt><dd class="prose">{{ $competitors }}</dd>@endif
                        </dl>
                    </div>
                </section>
            @endif

            @if($quote->target_audience || $quote->additional_info)
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-chat-left-text" aria-hidden="true"></i>Autres précisions</h5></div>
                    <div class="card-body">
                        <dl class="details">
                            @if($quote->target_audience)<dt>Public visé</dt><dd class="prose">{{ $quote->target_audience }}</dd>@endif
                            @if($quote->additional_info)<dt>Informations</dt><dd class="prose">{{ $quote->additional_info }}</dd>@endif
                        </dl>
                    </div>
                </section>
            @endif
        </div>

        <div class="col-12 col-lg-4 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-flag" aria-hidden="true"></i>Suivi</h5></div>
                <div class="card-body">
                    <form action="{{ route('dashboard.quotes.updateStatus', $quote) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <div class="mb-3">
                            <label for="status" class="form-label">Statut</label>
                            <select class="form-select" id="status" name="status">
                                @foreach(App\Models\Quote::STATUSES as $value => $text)
                                    <option value="{{ $value }}" @selected($quote->status === $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="admin_notes" class="form-label">Notes privées</label>
                            <textarea class="form-control" id="admin_notes" name="admin_notes" rows="5" placeholder="Visibles par vous seul">{{ $quote->admin_notes }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-gradient w-100"><i class="bi bi-check-lg" aria-hidden="true"></i>Enregistrer le suivi</button>
                    </form>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-person" aria-hidden="true"></i>Client</h5></div>
                <div class="card-body">
                    <dl class="details">
                        <dt>Nom</dt><dd>{{ $quote->full_name }}</dd>
                        <dt>Entreprise</dt><dd>{{ $quote->company ?: 'Particulier' }}</dd>
                        <dt>E-mail</dt><dd><a href="mailto:{{ $quote->email }}">{{ $quote->email }}</a></dd>
                        <dt>Téléphone</dt><dd><a href="tel:{{ $quote->phone }}">{{ $quote->phone }}</a></dd>
                        <dt>Ville</dt><dd>{{ collect([$quote->city, $quote->country])->filter()->implode(', ') ?: 'Non précisée' }}</dd>
                        <dt>Mis à jour</dt><dd>{{ $quote->updated_at->format('d/m/Y à H:i') }}</dd>
                    </dl>
                </div>
            </section>

            <form action="{{ route('dashboard.quotes.destroy', $quote) }}" method="POST" data-confirm="Supprimer définitivement cette demande de devis ?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer la demande</button>
            </form>
        </div>
    </div>
@endsection
