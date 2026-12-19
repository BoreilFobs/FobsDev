@extends('dashboard.layout')

@section('title', 'Vue d’ensemble')
@section('page-title', 'Vue d’ensemble')

@section('content')
    <x-admin.page-head :title="'Bonjour, '.(auth()->user()->name ?? 'Admin')" :subtitle="ucfirst(now()->locale('fr')->isoFormat('dddd D MMMM YYYY'))">
        <x-slot:actions>
            <a href="{{ route('dashboard.portfolio.create') }}" class="btn btn-gradient"><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter un projet</a>
            <a href="{{ route('dashboard.leads.create') }}" class="btn btn-outline-secondary"><i class="bi bi-crosshair" aria-hidden="true"></i>Nouveau lead</a>
        </x-slot:actions>
    </x-admin.page-head>

    <div class="stats">
        <x-admin.stat icon="file-earmark-text" tone="coral" :value="$newQuotesCount" label="Devis à traiter" :href="route('dashboard.quotes.index')" />
        <x-admin.stat icon="envelope" tone="amber" :value="$newContactsCount" label="Messages non lus" :href="route('dashboard.contacts.index')" />
        <x-admin.stat icon="alarm" tone="red" :value="$followUpCount" label="Leads à relancer" :href="route('dashboard.leads.index')" />
        <x-admin.stat icon="collection" tone="lagoon" :value="$activePortfolioCount.' / '.$portfolioCount" label="Projets en ligne" :href="route('dashboard.portfolio.index')" />
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-7">
            <section class="card h-100">
                <div class="card-header">
                    <h5><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Dernières demandes de devis</h5>
                    <a href="{{ route('dashboard.quotes.index') }}" class="btn btn-sm btn-outline-secondary">Tous les devis</a>
                </div>
                @forelse($recentQuotes as $quote)
                    <a href="{{ route('dashboard.quotes.show', $quote) }}" class="feed-item">
                        <span class="feed-main">
                            <b>{{ $quote->full_name }}</b>
                            <span class="cell-sub">{{ $quote->project_type_label }}, {{ number_format($quote->budget_range, 0, ',', ' ') }} €</span>
                        </span>
                        <span class="feed-end">
                            <span class="badge bg-{{ $quote->status_color }}">{{ $quote->status_label }}</span>
                            <time class="cell-sub" datetime="{{ $quote->created_at->toIso8601String() }}">{{ $quote->created_at->diffForHumans() }}</time>
                        </span>
                    </a>
                @empty
                    <x-admin.empty icon="file-earmark-text" text="Aucune demande de devis pour l’instant." />
                @endforelse
            </section>
        </div>

        <div class="col-12 col-xl-5">
            <section class="card h-100">
                <div class="card-header">
                    <h5><i class="bi bi-envelope" aria-hidden="true"></i>Derniers messages</h5>
                    <a href="{{ route('dashboard.contacts.index') }}" class="btn btn-sm btn-outline-secondary">Tous les messages</a>
                </div>
                @forelse($recentContacts as $contact)
                    <a href="{{ route('dashboard.contacts.show', $contact) }}" @class(['feed-item', 'is-new' => $contact->status === 'nouveau'])>
                        <span class="feed-main">
                            <b>{{ $contact->name }}</b>
                            <span class="cell-sub">{{ Str::limit($contact->subject, 48) }}</span>
                        </span>
                        <span class="feed-end">
                            <span class="badge bg-{{ $contact->status_color }}">{{ $contact->status_label }}</span>
                            <time class="cell-sub" datetime="{{ $contact->created_at->toIso8601String() }}">{{ $contact->created_at->diffForHumans() }}</time>
                        </span>
                    </a>
                @empty
                    <x-admin.empty icon="envelope-open" text="Aucun message reçu pour l’instant." />
                @endforelse
            </section>
        </div>

        @if($dueLeads->isNotEmpty())
            <div class="col-12">
                <section class="card">
                    <div class="card-header">
                        <h5><i class="bi bi-alarm" aria-hidden="true"></i>Leads à relancer</h5>
                        <a href="{{ route('dashboard.leads.index') }}" class="btn btn-sm btn-outline-secondary">Tous les leads</a>
                    </div>
                    @foreach($dueLeads as $lead)
                        <a href="{{ route('dashboard.leads.show', $lead) }}" class="feed-item">
                            <span class="feed-main">
                                <b>{{ $lead->company_name }}</b>
                                <span class="cell-sub">{{ $lead->contact_person ?: (App\Models\Lead::getCategories()[$lead->category] ?? $lead->category) }}</span>
                            </span>
                            <span class="feed-end">
                                <span class="badge bg-{{ $lead->status_color }}">{{ $lead->status_label }}</span>
                                <span class="cell-sub text-danger-emphasis">Relance prévue le {{ $lead->next_follow_up_date->format('d/m/Y') }}</span>
                            </span>
                        </a>
                    @endforeach
                </section>
            </div>
        @endif
    </div>
@endsection
