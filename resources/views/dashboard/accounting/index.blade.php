@extends('dashboard.layout')

@section('title', 'Comptabilité')
@section('page-title', 'Comptabilité')

@php
    $label = ucfirst($month->locale('fr')->isoFormat('MMMM YYYY'));
    $prev = $month->copy()->subMonth();
    $next = $month->copy()->addMonth();
    $categories = App\Models\Expense::CATEGORIES;
    $maxCategory = max(1, (float) $byCategory->max());
@endphp

@section('content')
    <x-admin.page-head title="Comptabilité" subtitle="L’argent reçu (les paiements des projets) et l’argent dépensé. Les dépenses récurrentes s’ajoutent seules chaque jour, semaine ou mois.">
        <x-slot:actions>
            <nav class="month-nav" aria-label="Changer de mois">
                <a href="{{ route('dashboard.accounting.index', ['mois' => $prev->format('Y-m')]) }}" class="btn btn-outline-secondary" aria-label="Mois précédent : {{ $prev->locale('fr')->isoFormat('MMMM YYYY') }}"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
                <span class="month-label">{{ $label }}</span>
                <a href="{{ route('dashboard.accounting.index', ['mois' => $next->format('Y-m')]) }}" class="btn btn-outline-secondary" aria-label="Mois suivant : {{ $next->locale('fr')->isoFormat('MMMM YYYY') }}"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            </nav>
        </x-slot:actions>
    </x-admin.page-head>

    <div class="stats">
        <x-admin.stat icon="arrow-down-left" :value="money($income)" :label="'Encaissé en '.$month->locale('fr')->isoFormat('MMMM')" />
        <x-admin.stat icon="arrow-up-right" :value="money($spent)" :label="'Dépensé en '.$month->locale('fr')->isoFormat('MMMM')" />
        <x-admin.stat icon="calculator" :value="money($income - $spent)" label="Résultat du mois" />
        <x-admin.stat icon="hourglass-split" :value="money($toReceive)" label="Reste à encaisser, tous projets" :href="route('dashboard.projects.index')" />
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-8 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-arrow-left-right" aria-hidden="true"></i>Mouvements de {{ mb_strtolower($label) }}</h5></div>
                @if($entries->isEmpty())
                    <x-admin.empty icon="journal" text="Aucun mouvement ce mois-ci." />
                @else
                    <ul class="ledger">
                        @foreach($entries as $entry)
                            @php $m = $entry['model']; @endphp
                            @if($entry['kind'] === 'in')
                                <li>
                                    <span class="ledger-date">{{ $m->paid_on->format('d/m') }}</span>
                                    <span class="ledger-main">
                                        <b>{{ $m->project->client_label }}</b>
                                        <span class="cell-sub"><a href="{{ route('dashboard.projects.show', $m->project) }}">{{ $m->project->title }}</a>, {{ $m->method_label }}</span>
                                    </span>
                                    <span class="is-in text-nowrap">+ {{ money($m->amount) }}</span>
                                    <a href="{{ route('dashboard.payments.receipt', $m) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" aria-label="Reçu {{ $m->number }}"><i class="bi bi-receipt" aria-hidden="true"></i></a>
                                </li>
                            @elseif($entry['kind'] === 'auto')
                                <li class="ledger-group">
                                    <details>
                                        <summary>
                                            <span class="ledger-date">{{ $entry['items']->last()->spent_on->format('d') }}–{{ $m->spent_on->format('d/m') }}</span>
                                            <span class="ledger-main">
                                                <b>{{ $m->label }}</b>
                                                <span class="cell-sub">{{ $m->category_label }}, automatique, {{ $entry['items']->count() }} fois. Ouvrir pour corriger un jour.</span>
                                            </span>
                                            <span class="is-out text-nowrap">− {{ money($entry['items']->sum('amount')) }}</span>
                                            <i class="bi bi-chevron-down ledger-toggle" aria-hidden="true"></i>
                                        </summary>
                                        <ul class="ledger">
                                            @foreach($entry['items'] as $e)@include('dashboard.accounting.partials.expense')@endforeach
                                        </ul>
                                    </details>
                                </li>
                            @else
                                @include('dashboard.accounting.partials.expense', ['e' => $m])
                            @endif
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card" id="recurrentes">
                <div class="card-header"><h5><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Dépenses récurrentes</h5></div>
                @if($recurring->isNotEmpty())
                    <ul class="ledger">
                        @foreach($recurring as $r)
                            <li @class(['is-paused' => ! $r->active])>
                                <span class="ledger-main">
                                    <b>{{ $r->label }}</b>
                                    <span class="cell-sub">{{ money($r->amount) }} {{ mb_strtolower($r->frequency_label) }}, {{ $categories[$r->category] ?? $r->category }}.
                                        @if($r->active) Prochaine le {{ $r->next_on->format('d/m/Y') }}@if($r->ends_on), jusqu’au {{ $r->ends_on->format('d/m/Y') }}@endif.
                                        @else En pause. @endif
                                    </span>
                                </span>
                                <form action="{{ route('dashboard.recurring.toggle', $r) }}" method="POST">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-{{ $r->active ? 'pause' : 'play' }}" aria-hidden="true"></i>{{ $r->active ? 'Pause' : 'Reprendre' }}</button>
                                </form>
                                <form action="{{ route('dashboard.recurring.destroy', $r) }}" method="POST" data-confirm="Arrêter « {{ $r->label }} » ? Les dépenses déjà comptées restent.">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Arrêter {{ $r->label }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="card-body">
                    <form action="{{ route('dashboard.recurring.store') }}" method="POST" class="inline-form">
                        @csrf
                        <div class="inline-form-wide">
                            <label class="form-label" for="r-label">Libellé</label>
                            <input class="form-control" id="r-label" name="label" required maxlength="255" placeholder="Publicité Facebook">
                        </div>
                        <div>
                            <label class="form-label" for="r-amount">Montant</label>
                            <input class="form-control" type="number" id="r-amount" name="amount" min="0.01" step="any" inputmode="decimal" required placeholder="2000">
                        </div>
                        <div>
                            <label class="form-label" for="r-frequency">Fréquence</label>
                            <select class="form-select" id="r-frequency" name="frequency">
                                @foreach(App\Models\RecurringExpense::FREQUENCIES as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="r-category">Catégorie</label>
                            <select class="form-select" id="r-category" name="category">
                                @foreach($categories as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="r-start">À partir du</label>
                            <input class="form-control" type="date" id="r-start" name="starts_on" required value="{{ today()->toDateString() }}">
                        </div>
                        <div>
                            <label class="form-label" for="r-end">Jusqu’au <span class="text-muted fw-normal">(facultatif)</span></label>
                            <input class="form-control" type="date" id="r-end" name="ends_on">
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter</button>
                    </form>
                    <p class="form-text mb-0">Exemple : publicité Facebook, 2 000 chaque jour. Une ligne de dépense est écrite pour chaque jour passé, que vous pouvez corriger si le montant réel diffère.</p>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-calendar3" aria-hidden="true"></i>Année {{ $month->year }}</h5></div>
                <div class="table-responsive">
                    <table class="table table-hover year-table">
                        <thead><tr><th scope="col">Mois</th><th scope="col" class="text-end">Encaissé</th><th scope="col" class="text-end">Dépensé</th><th scope="col" class="text-end">Résultat</th></tr></thead>
                        <tbody>
                            @foreach($year as $row)
                                <tr @class(['is-current' => $row['month']->isSameMonth($month)])>
                                    <th scope="row"><a href="{{ route('dashboard.accounting.index', ['mois' => $row['month']->format('Y-m')]) }}">{{ ucfirst($row['month']->locale('fr')->isoFormat('MMMM')) }}</a></th>
                                    <td class="text-end is-in">{{ $row['in'] ? money($row['in']) : '' }}</td>
                                    <td class="text-end is-out">{{ $row['out'] ? money($row['out']) : '' }}</td>
                                    <td class="text-end fw-semibold">{{ $row['in'] || $row['out'] ? money($row['in'] - $row['out']) : '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr><th scope="row">Total</th><td class="text-end is-in">{{ money($year->sum('in')) }}</td><td class="text-end is-out">{{ money($year->sum('out')) }}</td><td class="text-end fw-semibold">{{ money($year->sum('in') - $year->sum('out')) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-4 d-grid gap-3 align-content-start">
            <section class="card" id="depense">
                <div class="card-header"><h5><i class="bi bi-plus-circle" aria-hidden="true"></i>Ajouter une dépense</h5></div>
                <div class="card-body">
                    <form action="{{ route('dashboard.expenses.store') }}" method="POST" class="d-grid gap-3">
                        @csrf
                        <div>
                            <label class="form-label" for="x-label">Libellé</label>
                            <input class="form-control @error('label') is-invalid @enderror" id="x-label" name="label" required maxlength="255" placeholder="Nom de domaine client" value="{{ old('label') }}">
                        </div>
                        <div>
                            <label class="form-label" for="x-amount">Montant</label>
                            <input class="form-control @error('amount') is-invalid @enderror" type="number" id="x-amount" name="amount" min="0.01" step="any" inputmode="decimal" required value="{{ old('amount') }}">
                        </div>
                        <div>
                            <label class="form-label" for="x-date">Date</label>
                            <input class="form-control" type="date" id="x-date" name="spent_on" required value="{{ old('spent_on', today()->toDateString()) }}">
                        </div>
                        <div>
                            <label class="form-label" for="x-category">Catégorie</label>
                            <select class="form-select" id="x-category" name="category">
                                @foreach($categories as $value => $text)<option value="{{ $value }}" @selected(old('category') === $value)>{{ $text }}</option>@endforeach
                            </select>
                        </div>
                        @if($projects->isNotEmpty())
                            <div>
                                <label class="form-label" for="x-project">Pour un projet <span class="text-muted fw-normal">(facultatif)</span></label>
                                <select class="form-select" id="x-project" name="project_id">
                                    <option value="">Aucun</option>
                                    @foreach($projects as $id => $title)<option value="{{ $id }}" @selected(old('project_id') == $id)>{{ $title }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                        <div>
                            <label class="form-label" for="x-note">Note <span class="text-muted fw-normal">(facultatif)</span></label>
                            <input class="form-control" id="x-note" name="note" maxlength="255" value="{{ old('note') }}">
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Enregistrer la dépense</button>
                    </form>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-pie-chart" aria-hidden="true"></i>Dépenses par catégorie</h5></div>
                <div class="card-body">
                    @forelse($byCategory as $category => $total)
                        <div class="cat-row">
                            <span>{{ $categories[$category] ?? $category }}</span>
                            <b>{{ money($total) }}</b>
                            <span class="paid-bar paid-bar--out" aria-hidden="true"><i style="width: {{ round($total / $maxCategory * 100) }}%"></i></span>
                        </div>
                    @empty
                        <p class="text-muted mb-0">Aucune dépense ce mois-ci.</p>
                    @endforelse
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-currency-exchange" aria-hidden="true"></i>Devise</h5></div>
                <div class="card-body">
                    <form action="{{ route('dashboard.accounting.currency') }}" method="POST" class="d-flex gap-2">
                        @csrf @method('PUT')
                        <label class="visually-hidden" for="currency">Devise des montants</label>
                        <select class="form-select" id="currency" name="currency">
                            @foreach(App\Http\Controllers\AccountingController::CURRENCIES as $c)<option value="{{ $c }}" @selected($currency === $c)>{{ $c }}</option>@endforeach
                        </select>
                        <button type="submit" class="btn btn-outline-secondary">Enregistrer</button>
                    </form>
                    <p class="form-text mb-0">Utilisée pour tous les montants des projets et de la comptabilité. Les devis du site restent en euros.</p>
                </div>
            </section>
        </div>
    </div>
@endsection
