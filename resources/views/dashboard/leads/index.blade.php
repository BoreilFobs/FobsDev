@extends('dashboard.layout')

@section('title', 'Leads')
@section('page-title', 'Leads')

@php $categories = App\Models\Lead::getCategories(); @endphp

@section('content')
    <x-admin.page-head title="Leads" subtitle="Entreprises à démarcher, de la première analyse à la livraison du site.">
        <x-slot:actions>
            <a href="{{ route('dashboard.leads.create') }}" class="btn btn-gradient"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nouveau lead</a>
        </x-slot:actions>
    </x-admin.page-head>

    <div class="stats">
        <x-admin.stat icon="hourglass" tone="gray" :value="$stats['not_touched']" label="Pas encore contactés" :href="route('dashboard.leads.index', ['status' => 'not_touched'])" />
        <x-admin.stat icon="arrow-repeat" tone="sky" :value="$stats['in_progress']" label="En discussion" />
        <x-admin.stat icon="trophy" tone="lagoon" :value="$stats['completed']" label="Signés ou livrés" />
        <x-admin.stat icon="alarm" tone="red" :value="$stats['needs_followup']" label="Relances dues" />
    </div>

    <form action="{{ route('dashboard.leads.index') }}" method="GET" class="card mb-3" role="search">
        <div class="card-body row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label for="f-search" class="form-label">Rechercher</label>
                <input type="search" id="f-search" name="search" class="form-control" placeholder="Entreprise, contact, e-mail…" value="{{ request('search') }}">
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="f-status" class="form-label">Statut</label>
                <select id="f-status" name="status" class="form-select">
                    <option value="">Tous</option>
                    @foreach(App\Models\Lead::getStatuses() as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') == $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="f-category" class="form-label">Catégorie</label>
                <select id="f-category" name="category" class="form-select">
                    <option value="">Toutes</option>
                    @foreach($categories as $value => $label)
                        <option value="{{ $value }}" @selected(request('category') == $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="f-priority" class="form-label">Priorité</label>
                <select id="f-priority" name="priority" class="form-select">
                    <option value="">Toutes</option>
                    @foreach(App\Models\Lead::getPriorities() as $value => $label)
                        <option value="{{ $value }}" @selected(request('priority') == $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrer</button>
                @if(request()->hasAny(['search', 'status', 'category', 'priority']))
                    <a href="{{ route('dashboard.leads.index') }}" class="btn btn-outline-secondary" title="Effacer les filtres" aria-label="Effacer les filtres"><i class="bi bi-x-lg" aria-hidden="true"></i></a>
                @endif
            </div>
        </div>
    </form>

    <section class="card">
        @if($leads->isEmpty())
            <x-admin.empty icon="crosshair" :text="request()->hasAny(['search', 'status', 'category', 'priority']) ? 'Aucun lead ne correspond à ces filtres.' : 'Aucun lead pour l’instant.'">
                <a href="{{ route('dashboard.leads.create') }}" class="btn btn-gradient mt-2"><i class="bi bi-plus-lg" aria-hidden="true"></i>Créer un lead</a>
            </x-admin.empty>
        @else
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-cards">
                        <thead>
                            <tr>
                                <th scope="col">Entreprise</th>
                                <th scope="col">Catégorie</th>
                                <th scope="col">Statut</th>
                                <th scope="col">Priorité</th>
                                <th scope="col">Contact</th>
                                <th scope="col">Relance</th>
                                <th scope="col"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($leads as $lead)
                                <tr>
                                    <td data-label="Entreprise">
                                        <a href="{{ route('dashboard.leads.show', $lead) }}" class="link-light fw-semibold text-decoration-none">{{ $lead->company_name }}</a>
                                        <span class="cell-sub">#{{ $lead->id }}</span>
                                    </td>
                                    <td data-label="Catégorie">{{ $categories[$lead->category] ?? $lead->category }}</td>
                                    <td data-label="Statut"><span class="badge bg-{{ $lead->status_color }}">{{ $lead->status_label }}</span></td>
                                    <td data-label="Priorité"><span class="badge bg-{{ $lead->priority_color }}">{{ $lead->priority_label }}</span></td>
                                    <td data-label="Contact">
                                        {{ $lead->contact_person ?: '—' }}
                                        @if($lead->contact_email)<span class="cell-sub">{{ $lead->contact_email }}</span>@endif
                                    </td>
                                    <td data-label="Relance" class="text-nowrap">
                                        @if($lead->next_follow_up_date)
                                            {{ $lead->next_follow_up_date->format('d/m/Y') }}
                                            @if($lead->is_overdue)<span class="badge bg-danger ms-1">En retard</span>@endif
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="cell-actions text-end">
                                        <div class="btn-group">
                                            <a href="{{ route('dashboard.leads.show', $lead) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye" aria-hidden="true"></i>Ouvrir</a>
                                            <a href="{{ route('dashboard.leads.edit', $lead) }}" class="btn btn-sm btn-outline-secondary" aria-label="Modifier {{ $lead->company_name }}"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                                            <form action="{{ route('dashboard.leads.destroy', $lead) }}" method="POST" data-confirm="Supprimer le lead {{ $lead->company_name }} ?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Supprimer {{ $lead->company_name }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <x-admin.pager :items="$leads->withQueryString()" />
        @endif
    </section>
@endsection
