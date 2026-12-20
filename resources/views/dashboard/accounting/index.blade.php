@extends('dashboard.layout')

@section('title', 'Comptabilité')
@section('page-title', 'Comptabilité')

@php
    $label = ucfirst($month->locale('fr')->isoFormat('MMMM YYYY'));
    $prev = $month->copy()->subMonth();
    $next = $month->copy()->addMonth();
    $categories = App\Models\Expense::CATEGORIES;
    $maxCategory = max(1, (float) $byCategory->max());
    $yearMonths = collect(range(1, 12))->map(fn ($m) => $month->copy()->month($m)->locale('fr'));
    $expenseFields = ['kind', 'label', 'amount', 'category', 'spent_on', 'project_id', 'note', 'frequency', 'starts_on', 'ends_on'];
@endphp

@section('content')
    <x-admin.page-head title="Comptabilité" subtitle="L’argent reçu des projets et l’argent dépensé, mois par mois.">
        <x-slot:actions>
            <nav class="month-nav" aria-label="Changer de mois">
                <a href="{{ route('dashboard.accounting.index', ['mois' => $prev->format('Y-m')]) }}" class="btn btn-outline-secondary" aria-label="Mois précédent : {{ $prev->locale('fr')->isoFormat('MMMM YYYY') }}"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
                <span class="month-label">{{ $label }}</span>
                <a href="{{ route('dashboard.accounting.index', ['mois' => $next->format('Y-m')]) }}" class="btn btn-outline-secondary" aria-label="Mois suivant : {{ $next->locale('fr')->isoFormat('MMMM YYYY') }}"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
            </nav>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#nouvelle-depense"><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter une dépense</button>
        </x-slot:actions>
    </x-admin.page-head>

    <div class="stats">
        <x-admin.stat icon="arrow-down-left" :value="money($income)" :label="'Encaissé en '.$month->locale('fr')->isoFormat('MMMM')" :sub="$last['label'].' : '.money($last['in'])" />
        <x-admin.stat icon="arrow-up-right" :value="money($spent)" :label="'Dépensé en '.$month->locale('fr')->isoFormat('MMMM')" :sub="$last['label'].' : '.money($last['out'])" />
        <x-admin.stat icon="calculator" :value="money($income - $spent)" label="Résultat du mois" :sub="$last['label'].' : '.money($last['in'] - $last['out'])" />
        <x-admin.stat icon="hourglass-split" :value="money($toReceive)" label="Reste à encaisser" sub="Sur tous les projets" :href="route('dashboard.projects.index')" />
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

            <x-admin.chart :title="'Année '.$month->year" icon="calendar3" :labels="$yearMonths->map(fn ($m) => $m->isoFormat('MMM'))->all()" :full="$yearMonths->map(fn ($m) => ucfirst($m->isoFormat('MMMM')))->all()"
                :summary="'Encaissé et dépensé par mois en '.$month->year.'.'"
                :series="[['name' => 'Encaissé', 'values' => $year['in'], 'color' => 1], ['name' => 'Dépensé', 'values' => $year['out'], 'color' => 2]]">
                <x-slot:foot>
                    <tr><th scope="row">Total {{ $month->year }}</th><td class="text-end">{{ money(array_sum($year['in'])) }}</td><td class="text-end">{{ money(array_sum($year['out'])) }}</td></tr>
                    <tr><th scope="row">Résultat</th><td class="text-end" colspan="2">{{ money(array_sum($year['in']) - array_sum($year['out'])) }}</td></tr>
                </x-slot:foot>
            </x-admin.chart>
        </div>

        <div class="col-12 col-xl-4 d-grid gap-3 align-content-start">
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

            <section class="card" id="recurrentes">
                <div class="card-header"><h5><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Dépenses récurrentes</h5></div>
                @if($recurring->isEmpty())
                    <p class="card-body text-muted mb-0">Aucune. Une publicité payée chaque jour ou un abonnement mensuel s’ajoute avec « Ajouter une dépense », en choisissant « Récurrente ».</p>
                @else
                    <ul class="ledger ledger--compact">
                        @foreach($recurring as $r)
                            <li @class(['is-paused' => ! $r->active])>
                                <span class="ledger-main">
                                    <b>{{ $r->label }}</b>
                                    <span class="cell-sub">{{ money($r->amount) }} {{ mb_strtolower($r->frequency_label) }}</span>
                                    <span class="cell-sub">@if($r->active)Prochaine le {{ $r->next_on->format('d/m/Y') }}@if($r->ends_on), jusqu’au {{ $r->ends_on->format('d/m/Y') }}@endif @else En pause @endif</span>
                                </span>
                                <form action="{{ route('dashboard.recurring.toggle', $r) }}" method="POST">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="{{ $r->active ? 'Mettre en pause' : 'Reprendre' }} : {{ $r->label }}" title="{{ $r->active ? 'Mettre en pause' : 'Reprendre' }}"><i class="bi bi-{{ $r->active ? 'pause' : 'play' }}" aria-hidden="true"></i></button>
                                </form>
                                <form action="{{ route('dashboard.recurring.destroy', $r) }}" method="POST" data-confirm="Arrêter « {{ $r->label }} » ? Les dépenses déjà comptées restent.">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Arrêter {{ $r->label }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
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

    <x-admin.modal id="nouvelle-depense" title="Ajouter une dépense" :open="$errors->hasAny($expenseFields)">
        <form action="{{ route('dashboard.expenses.store') }}" method="POST" class="expense-form">
            @csrf
            <div class="modal-body d-grid gap-3">
                <fieldset>
                    <legend class="form-label">Cette dépense revient-elle ?</legend>
                    <div class="segmented segmented--fill">
                        <input type="radio" class="btn-check" name="kind" id="kind-once" value="une-fois" @checked(old('kind', 'une-fois') !== 'recurrente')>
                        <label class="btn" for="kind-once"><i class="bi bi-receipt" aria-hidden="true"></i>Une seule fois</label>
                        <input type="radio" class="btn-check" name="kind" id="kind-recurring" value="recurrente" @checked(old('kind') === 'recurrente')>
                        <label class="btn" for="kind-recurring"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Récurrente</label>
                    </div>
                </fieldset>

                <div>
                    <label class="form-label" for="x-label">Libellé</label>
                    <input class="form-control @error('label') is-invalid @enderror" id="x-label" name="label" required maxlength="255" placeholder="Nom de domaine d’un client, publicité Facebook…" value="{{ old('label') }}">
                    @error('label')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="x-amount">Montant, en {{ $currency }}</label>
                        <input class="form-control @error('amount') is-invalid @enderror" type="number" id="x-amount" name="amount" min="0.01" step="any" inputmode="decimal" required value="{{ old('amount') }}">
                        @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="x-category">Catégorie</label>
                        <select class="form-select" id="x-category" name="category">
                            @foreach($categories as $value => $text)<option value="{{ $value }}" @selected(old('category') === $value)>{{ $text }}</option>@endforeach
                        </select>
                    </div>
                </div>

                <div class="if-once row g-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="x-date">Date</label>
                        <input class="form-control @error('spent_on') is-invalid @enderror" type="date" id="x-date" name="spent_on" value="{{ old('spent_on', today()->toDateString()) }}">
                        @error('spent_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @if($projects->isNotEmpty())
                        <div class="col-sm-6">
                            <label class="form-label" for="x-project">Pour un projet <span class="text-muted fw-normal">(facultatif)</span></label>
                            <select class="form-select" id="x-project" name="project_id">
                                <option value="">Aucun</option>
                                @foreach($projects as $id => $title)<option value="{{ $id }}" @selected(old('project_id') == $id)>{{ $title }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-12">
                        <label class="form-label" for="x-note">Note <span class="text-muted fw-normal">(facultatif)</span></label>
                        <input class="form-control" id="x-note" name="note" maxlength="255" value="{{ old('note') }}">
                    </div>
                </div>

                <div class="if-recurring row g-3">
                    <div class="col-sm-4">
                        <label class="form-label" for="x-frequency">Revient</label>
                        <select class="form-select" id="x-frequency" name="frequency">
                            @foreach(App\Models\RecurringExpense::FREQUENCIES as $value => $text)<option value="{{ $value }}" @selected(old('frequency', 'mois') === $value)>{{ $text }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="x-start">À partir du</label>
                        <input class="form-control @error('starts_on') is-invalid @enderror" type="date" id="x-start" name="starts_on" value="{{ old('starts_on', today()->toDateString()) }}">
                        @error('starts_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="x-end">Jusqu’au <span class="text-muted fw-normal">(facultatif)</span></label>
                        <input class="form-control @error('ends_on') is-invalid @enderror" type="date" id="x-end" name="ends_on" value="{{ old('ends_on') }}">
                        @error('ends_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <p class="form-text col-12 mt-2">Une ligne s’ajoute seule à chaque échéance, les jours déjà passés compris. Pour un 1er du mois, choisissez « Chaque mois » à partir d’un 1er.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>Enregistrer la dépense</button>
            </div>
        </form>
    </x-admin.modal>
@endsection
