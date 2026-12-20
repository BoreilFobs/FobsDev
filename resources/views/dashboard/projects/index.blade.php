@extends('dashboard.layout')

@section('title', 'Projets')
@section('page-title', 'Projets')

@php $tabs = ['en_cours' => 'En cours', 'livre' => 'Livrés', 'annule' => 'Annulés', 'tous' => 'Tous']; @endphp

@section('content')
    <x-admin.page-head title="Projets" subtitle="Le travail signé pour des clients (prix, paiements, reste à encaisser) et vos projets internes. Leurs tâches se gèrent dans Tâches.">
        <x-slot:actions>
            <a href="{{ route('dashboard.projects.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nouveau projet</a>
        </x-slot:actions>
    </x-admin.page-head>

    <div class="stats">
        <x-admin.stat icon="briefcase" :value="money($totals['amount'])" label="Signé (hors annulés)" />
        <x-admin.stat icon="cash-coin" :value="money($totals['paid'])" label="Déjà encaissé" />
        <x-admin.stat icon="hourglass-split" :value="money($totals['balance'])" label="Reste à encaisser" />
    </div>

    <nav class="segmented mb-3" aria-label="Filtrer les projets">
        @foreach($tabs as $key => $label)
            <a href="{{ route('dashboard.projects.index', ['statut' => $key]) }}" class="btn btn-sm" @if($status === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <section class="card">
        @if($projects->isEmpty())
            <x-admin.empty icon="briefcase" text="Aucun projet ici. Un projet client se crée depuis un prospect ou un devis accepté ; un projet interne avec le bouton Nouveau projet." />
        @else
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-cards">
                        <thead>
                            <tr>
                                <th scope="col">Projet</th>
                                <th scope="col">Livraison</th>
                                <th scope="col" class="text-end">Prix</th>
                                <th scope="col">Payé</th>
                                <th scope="col" class="text-end">Reste</th>
                                <th scope="col">Statut</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($projects as $project)
                                @php $pct = $project->amount > 0 ? min(100, round($project->paid / $project->amount * 100)) : 0; @endphp
                                <tr>
                                    <td data-label="Projet">
                                        <a href="{{ route('dashboard.projects.show', $project) }}" class="row-link">{{ $project->title }}</a>
                                        <span class="cell-sub">{{ $project->client_label }}</span>
                                    </td>
                                    <td data-label="Livraison">
                                        @if($project->due_on)
                                            <span @class(['task-due', 'is-late' => $project->status === 'en_cours' && $project->due_on->lt(today())])>{{ $project->status === 'en_cours' ? day_label($project->due_on) : $project->due_on->format('d/m/Y') }}</span>
                                        @else <span class="text-muted">Pas de date</span> @endif
                                    </td>
                                    <td data-label="Prix" class="text-md-end text-nowrap">{{ money($project->amount) }}</td>
                                    <td data-label="Payé">
                                        <span class="paid-bar" role="img" aria-label="Payé à {{ $pct }} %"><i style="width: {{ $pct }}%"></i></span>
                                        <span class="cell-sub">{{ money($project->paid) }}, {{ $pct }} %</span>
                                    </td>
                                    <td data-label="Reste" @class(['text-md-end text-nowrap', 'fw-semibold' => $project->balance > 0])>{{ money($project->balance) }}</td>
                                    <td data-label="Statut"><span class="badge bg-{{ $project->status_color }}">{{ $project->status_label }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </section>
@endsection
