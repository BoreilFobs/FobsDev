@extends('dashboard.layout')

@section('title', $project->title)
@section('page-title', 'Projets')

@php
    $wa = whatsapp_url($project->client_phone);
    $pct = $project->amount > 0 ? min(100, round($project->paid / $project->amount * 100)) : 0;
@endphp

@section('content')
    <x-admin.page-head :title="$project->title" :subtitle="$project->client_label" :back="route('dashboard.projects.index')">
        <x-slot:meta>
            <div class="chips mt-2">
                <span class="badge bg-{{ $project->status_color }}">{{ $project->status_label }}</span>
                @if($project->status === 'en_cours' && $project->due_on)
                    <span @class(['badge', 'bg-danger' => $project->due_on->lt(today()), 'bg-secondary' => ! $project->due_on->lt(today())])>Livraison : {{ day_label($project->due_on) }}</span>
                @endif
                @if($project->balance <= 0 && $project->amount > 0)<span class="badge bg-success">Payé</span>@endif
            </div>
        </x-slot:meta>
        <x-slot:actions>
            @if($project->client_phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $project->client_phone) }}" class="btn btn-outline-secondary"><i class="bi bi-telephone" aria-hidden="true"></i>Appeler</a>@endif
            @if($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-outline-success"><i class="bi bi-whatsapp" aria-hidden="true"></i>WhatsApp</a>@endif
            @if($project->client_email)<a href="mailto:{{ $project->client_email }}" class="btn btn-outline-secondary"><i class="bi bi-envelope" aria-hidden="true"></i>E-mail</a>@endif
            <a href="{{ route('dashboard.projects.edit', $project) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil" aria-hidden="true"></i>Modifier</a>
        </x-slot:actions>
    </x-admin.page-head>

    <div class="row g-3">
        <div class="col-12 col-lg-8 d-grid gap-3 align-content-start">
            @if($project->client_name || $project->amount > 0 || $project->payments->isNotEmpty())
            <section class="card" id="paiements">
                <div class="card-header">
                    <h5><i class="bi bi-cash-coin" aria-hidden="true"></i>Paiements</h5>
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#nouveau-paiement"><i class="bi bi-plus-lg" aria-hidden="true"></i>Enregistrer un paiement</button>
                </div>
                <div class="card-body">
                    <dl class="money-sum">
                        <div><dt>Prix convenu</dt><dd>{{ money($project->amount) }}</dd></div>
                        <div><dt>Encaissé</dt><dd class="is-in">{{ money($project->paid) }}</dd></div>
                        <div><dt>Reste à payer</dt><dd @class(['is-out' => $project->balance > 0])>{{ money($project->balance) }}</dd></div>
                    </dl>
                    <span class="paid-bar paid-bar--lg" role="img" aria-label="Payé à {{ $pct }} %"><i style="width: {{ $pct }}%"></i></span>
                </div>

                @if($project->payments->isNotEmpty())
                    <ul class="ledger">
                        @foreach($project->payments as $payment)
                            <li>
                                <span class="ledger-main">
                                    <b>{{ money($payment->amount) }}</b>
                                    <span class="cell-sub">{{ $payment->paid_on->format('d/m/Y') }}, {{ $payment->method_label }}@if($payment->note), {{ $payment->note }}@endif</span>
                                </span>
                                <a href="{{ route('dashboard.payments.receipt', $payment) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener"><i class="bi bi-receipt" aria-hidden="true"></i>Reçu {{ $payment->number }}</a>
                                <form action="{{ route('dashboard.payments.destroy', $payment) }}" method="POST" data-confirm="Supprimer le paiement {{ $payment->number }} ? Le reçu ne sera plus valable.">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Supprimer le paiement {{ $payment->number }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            @endif

            <x-admin.journal :subject="$project" type="project" />

            @if($expenses->isNotEmpty())
                <section class="card">
                    <div class="card-header">
                        <h5><i class="bi bi-wallet2" aria-hidden="true"></i>Dépenses liées</h5>
                        <span class="text-muted">{{ money($expenses->sum('amount')) }}</span>
                    </div>
                    <ul class="ledger">
                        @foreach($expenses as $expense)
                            <li><span class="ledger-main"><b>{{ $expense->label }}</b><span class="cell-sub">{{ $expense->spent_on->format('d/m/Y') }}, {{ $expense->category_label }}</span></span><span class="is-out">− {{ money($expense->amount) }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <div class="col-12 col-lg-4 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-check2-square" aria-hidden="true"></i>Tâches</h5></div>
                @if($tasks->isNotEmpty())
                    <ul class="tasks">
                        @foreach($tasks as $task)<x-admin.task :task="$task" :show-subject="false" />@endforeach
                    </ul>
                @endif
                <div class="card-body"><x-admin.task-add :subject="'project:'.$project->id" /></div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-info-circle" aria-hidden="true"></i>Détails</h5></div>
                <div class="card-body">
                    <dl class="details">
                        <dt>Client</dt><dd>{{ $project->client_label }}</dd>
                        @if($project->client_phone)<dt>Téléphone</dt><dd><a href="tel:{{ preg_replace('/[^\d+]/', '', $project->client_phone) }}">{{ $project->client_phone }}</a></dd>@endif
                        @if($project->client_email)<dt>E-mail</dt><dd><a href="mailto:{{ $project->client_email }}">{{ $project->client_email }}</a></dd>@endif
                        <dt>Début</dt><dd>{{ $project->starts_on?->format('d/m/Y') ?? 'Non précisé' }}</dd>
                        <dt>Livraison</dt><dd>{{ $project->due_on?->format('d/m/Y') ?? 'Non précisée' }}</dd>
                        @if($project->lead)<dt>Prospect</dt><dd><a href="{{ route('dashboard.leads.show', $project->lead) }}">{{ $project->lead->company_name }}</a></dd>@endif
                        @if($project->quote)<dt>Devis</dt><dd><a href="{{ route('dashboard.quotes.show', $project->quote) }}">Devis n° {{ $project->quote->id }}</a></dd>@endif
                    </dl>
                    @if($project->notes)<p class="prose mt-3 mb-0">{{ $project->notes }}</p>@endif
                </div>
            </section>

            <form action="{{ route('dashboard.projects.destroy', $project) }}" method="POST" data-confirm="Supprimer le projet {{ $project->title }} et ses {{ $project->payments->count() }} paiements ?">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer le projet</button>
            </form>
        </div>
    </div>
    <x-admin.modal id="nouveau-paiement" :title="'Paiement pour '.$project->title" :open="$errors->hasAny(['amount', 'paid_on', 'method', 'note'])">
        <form action="{{ route('dashboard.payments.store', $project) }}" method="POST">
            @csrf
            <div class="modal-body row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="p-amount">Montant reçu, en {{ App\Models\Setting::get('currency', 'FCFA') }}</label>
                    <input class="form-control @error('amount') is-invalid @enderror" type="number" id="p-amount" name="amount" min="0.01" step="any" inputmode="decimal" required value="{{ old('amount', $project->balance > 0 ? $project->balance + 0 : '') }}">
                    @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @if($project->balance > 0)<span class="form-text">Reste à payer : {{ money($project->balance) }}</span>@endif
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="p-date">Reçu le</label>
                    <input class="form-control @error('paid_on') is-invalid @enderror" type="date" id="p-date" name="paid_on" required value="{{ old('paid_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}">
                    @error('paid_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="p-method">Moyen</label>
                    <select class="form-select" id="p-method" name="method">
                        @foreach(App\Models\Payment::METHODS as $value => $label)<option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="p-note">Note <span class="text-muted fw-normal">(facultatif)</span></label>
                    <input class="form-control" id="p-note" name="note" maxlength="255" placeholder="Acompte de 50 %" value="{{ old('note') }}">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>Enregistrer le paiement</button>
            </div>
        </form>
    </x-admin.modal>
@endsection
