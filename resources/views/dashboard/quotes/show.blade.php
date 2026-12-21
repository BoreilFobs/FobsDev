@extends('dashboard.layout')

@section('title', 'Devis n° '.$quote->id)
@section('page-title', 'Devis')

@php
    $label = fn ($v) => ucfirst(str_replace('_', ' ', $v));
    $wa = whatsapp_url($quote->phone);
    $tasks = $quote->tasks()->orderByRaw('done_at is not null')->orderByRaw('due_on is null')->orderBy('due_on')->get();
    $project = App\Models\Project::where('quote_id', $quote->id)->first();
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
            @if($quote->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $quote->phone) }}" class="btn btn-outline-secondary"><i class="bi bi-telephone" aria-hidden="true"></i>Appeler</a>@endif
            @if($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-outline-success"><i class="bi bi-whatsapp" aria-hidden="true"></i>WhatsApp</a>@endif
            <a href="mailto:{{ $quote->email }}" class="btn btn-outline-secondary"><i class="bi bi-envelope" aria-hidden="true"></i>E-mail</a>
            @if($project)
                <a href="{{ route('dashboard.projects.show', $project) }}" class="btn btn-outline-primary"><i class="bi bi-briefcase" aria-hidden="true"></i>Voir le projet</a>
            @else
                <a href="{{ route('dashboard.projects.create', ['quote' => $quote->id]) }}" class="btn btn-primary"><i class="bi bi-briefcase" aria-hidden="true"></i>Accepté : créer le projet</a>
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
                        @if($quote->activity)<dt>Activité</dt><dd>{{ $quote->activity }}</dd>@endif
                        <dt>Type</dt><dd>{{ $quote->project_type_label }}</dd>
                        @if($quote->goal)<dt>Objectif</dt><dd>{{ App\Models\Quote::GOALS[$quote->goal] ?? $quote->goal }}</dd>@endif
                        @if($quote->target_audience)<dt>Pour qui</dt><dd class="prose">{{ $quote->target_audience }}</dd>@endif
                        @if($quote->number_of_pages)<dt>Pages</dt><dd>{{ $quote->number_of_pages }}</dd>@endif
                        @if($quote->products)<dt>Produits</dt><dd>{{ App\Models\Quote::PRODUCTS[$quote->products] ?? $quote->products }}</dd>@endif
                        @if(! empty($quote->payments))
                            <dt>Paiements</dt>
                            <dd class="chips">@foreach($quote->payments as $payment)<span class="badge bg-secondary">{{ App\Models\Quote::PAYMENTS[$payment] ?? $payment }}</span>@endforeach</dd>
                        @endif
                        @if($quote->platforms)<dt>Téléphones</dt><dd>{{ App\Models\Quote::PLATFORMS[$quote->platforms] ?? $quote->platforms }}</dd>@endif
                        @if($quote->user_roles)<dt>Qui se connecte</dt><dd class="prose">{{ $quote->user_roles }}</dd>@endif
                        @if($quote->has_existing_site)
                            <dt>Site actuel</dt>
                            <dd>@if($quote->existing_site_url)<a href="{{ $quote->existing_site_url }}" target="_blank" rel="noopener">{{ $quote->existing_site_url }}</a>@else Oui, sans adresse donnée @endif</dd>
                        @endif
                        @if($quote->site_issues)<dt>Ce qui ne va plus</dt><dd class="prose">{{ $quote->site_issues }}</dd>@endif
                        <dt>Budget</dt><dd class="fw-semibold">{{ $quote->budget_label }}</dd>
                        <dt>Délai souhaité</dt><dd>{{ $quote->deadline_label }}</dd>
                    </dl>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-box-seam" aria-hidden="true"></i>Ce qui est déjà prêt</h5></div>
                <div class="card-body">
                    <dl class="details">
                        @foreach(['need_content_writing' => ['Textes', 'Fournis par le client', 'À écrire'], 'need_photos' => ['Photos', 'Fournies par le client', 'À trouver ou à faire'], 'need_logo_design' => ['Logo', 'Fourni par le client', 'À créer'], 'need_hosting' => ['Domaine et hébergement', 'Déjà pris', 'À prendre']] as $field => [$what, $ready, $todo])
                            <dt>{{ $what }}</dt><dd>@if($quote->$field)<span class="badge bg-primary">{{ $todo }}</span>@else{{ $ready }}@endif</dd>
                        @endforeach
                        @if($quote->maintenance)<dt>Après la mise en ligne</dt><dd>{{ App\Models\Quote::MAINTENANCE[$quote->maintenance] ?? $quote->maintenance }}</dd>@endif
                    </dl>
                </div>
            </section>

            @if(! empty($quote->features))
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-ui-checks" aria-hidden="true"></i>Fonctionnalités souhaitées</h5></div>
                    <div class="card-body chips">
                        @foreach($quote->features as $feature)<span class="badge bg-success">{{ App\Models\Quote::FEATURES[$feature] ?? $label($feature) }}</span>@endforeach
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

            @if($quote->additional_info)
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-chat-left-text" aria-hidden="true"></i>Autres précisions</h5></div>
                    <div class="card-body"><p class="prose mb-0">{{ $quote->additional_info }}</p></div>
                </section>
            @endif
            <x-admin.journal :subject="$quote" type="quote" />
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
                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check-lg" aria-hidden="true"></i>Enregistrer le suivi</button>
                    </form>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-check2-square" aria-hidden="true"></i>Tâches</h5></div>
                @if($tasks->isNotEmpty())
                    <ul class="tasks">
                        @foreach($tasks as $task)<x-admin.task :task="$task" :show-subject="false" />@endforeach
                    </ul>
                @endif
                <div class="card-body"><x-admin.task-add :subject="'quote:'.$quote->id" /></div>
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
