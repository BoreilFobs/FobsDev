@extends('dashboard.layout')

@section('title', 'Demandes de devis')
@section('page-title', 'Devis')

@section('content')
    <x-admin.page-head title="Demandes de devis" subtitle="Envoyées depuis le formulaire de devis du site." />

    <div class="stats">
        <x-admin.stat icon="inbox" tone="coral" :value="$counts['nouveau'] ?? 0" label="Nouveaux" />
        <x-admin.stat icon="hourglass-split" tone="sky" :value="($counts['en_cours'] ?? 0) + ($counts['devis_envoye'] ?? 0)" label="En cours ou devis envoyé" />
        <x-admin.stat icon="hand-thumbs-up" tone="lagoon" :value="($counts['accepte'] ?? 0) + ($counts['termine'] ?? 0)" label="Acceptés ou terminés" />
        <x-admin.stat icon="stack" tone="gray" :value="$quotes->total()" label="Au total" />
    </div>

    <section class="card">
        @if($quotes->isEmpty())
            <x-admin.empty icon="file-earmark-text" text="Aucune demande de devis pour l’instant." />
        @else
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-cards">
                        <thead>
                            <tr>
                                <th scope="col">N°</th>
                                <th scope="col">Client</th>
                                <th scope="col">Projet</th>
                                <th scope="col">Budget</th>
                                <th scope="col">Délai</th>
                                <th scope="col">Statut</th>
                                <th scope="col">Reçu</th>
                                <th scope="col"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($quotes as $quote)
                                <tr @class(['row-new' => $quote->status === 'nouveau'])>
                                    <td data-label="N°" class="cell-id">#{{ $quote->id }}</td>
                                    <td data-label="Client">
                                        <a href="{{ route('dashboard.quotes.show', $quote) }}" class="link-light fw-semibold text-decoration-none">{{ $quote->full_name }}</a>
                                        <span class="cell-sub">{{ $quote->company ?: 'Particulier' }}, {{ $quote->email }}</span>
                                    </td>
                                    <td data-label="Projet">{{ $quote->project_type_label }}</td>
                                    <td data-label="Budget" class="text-nowrap">{{ number_format($quote->budget_range, 0, ',', ' ') }} €</td>
                                    <td data-label="Délai" class="text-nowrap">{{ $quote->deadline_label }}</td>
                                    <td data-label="Statut"><span class="badge bg-{{ $quote->status_color }}">{{ $quote->status_label }}</span></td>
                                    <td data-label="Reçu" class="text-nowrap">
                                        {{ $quote->created_at->format('d/m/Y') }}
                                        <span class="cell-sub">{{ $quote->created_at->diffForHumans() }}</span>
                                    </td>
                                    <td class="cell-actions text-end">
                                        <div class="btn-group">
                                            <a href="{{ route('dashboard.quotes.show', $quote) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye" aria-hidden="true"></i>Ouvrir</a>
                                            <form action="{{ route('dashboard.quotes.destroy', $quote) }}" method="POST" data-confirm="Supprimer la demande de {{ $quote->full_name }} ?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Supprimer la demande de {{ $quote->full_name }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <x-admin.pager :items="$quotes" />
        @endif
    </section>
@endsection
