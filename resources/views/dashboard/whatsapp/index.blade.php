@extends('dashboard.layout')

@section('title', 'Prospection WhatsApp')
@section('page-title', 'Prospection WhatsApp')

@php
    $state = $status['state'];
    $phone = fn (?string $n) => $n && strlen($n) === 12 ? '+'.substr($n, 0, 3).' '.substr($n, 3, 3).' '.substr($n, 6, 2).' '.substr($n, 8, 2).' '.substr($n, 10, 2) : ($n ? '+'.$n : '');
    $ai = App\Services\Prospection::aiAvailable();
    $assistantOn = App\Services\Assistant::enabled();
@endphp

@section('content')
    <x-admin.page-head title="Prospection WhatsApp" subtitle="Écrire aux prospects depuis votre numéro, et retrouver leurs réponses dans leur journal." />

    <div class="row g-3">
        <div class="col-12 col-xl-8 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header">
                    <h5><i class="bi bi-send" aria-hidden="true"></i>À contacter <span class="text-muted fw-normal">(<span data-to-contact-count>{{ $toContact->count() }}</span>)</span></h5>
                    <form action="{{ route('dashboard.whatsapp') }}" method="GET" data-autosubmit class="d-flex align-items-center gap-2">
                        <label for="f-cat" class="visually-hidden">Secteur</label>
                        <select id="f-cat" name="categorie" class="form-select form-select-sm">
                            <option value="">Tous les secteurs</option>
                            @foreach($categories as $value => $label)<option value="{{ $value }}" @selected(request('categorie') === $value)>{{ $label }}</option>@endforeach
                        </select>
                        <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Filtrer</button></noscript>
                    </form>
                </div>
                @if($toContact->isEmpty())
                    <x-admin.empty icon="whatsapp" :text="request('categorie') ? 'Aucun prospect de ce secteur à contacter.' : 'Aucun prospect à contacter : il faut un numéro de téléphone et l’étape « Pas contacté » ou « Analysé ».'">
                        <a href="{{ route('dashboard.leads.create') }}" class="btn btn-primary mt-2"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nouveau prospect</a>
                    </x-admin.empty>
                @else
                    @error('lead_ids')<div class="alert alert-danger m-3 mb-0">{{ $message }}</div>@enderror
                    <div class="table-responsive">
                        <table class="table table-hover table-cards mb-0">
                            <thead>
                                <tr>
                                    <th scope="col" class="cell-check"><span class="visually-hidden">Choisir</span></th>
                                    <th scope="col">Entreprise</th>
                                    <th scope="col">Téléphone</th>
                                    <th scope="col">Étape</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($toContact as $lead)
                                    <tr>
                                        <td class="cell-check"><input class="form-check-input" type="checkbox" name="lead_ids[]" value="{{ $lead->id }}" form="envoi-groupe" id="l-{{ $lead->id }}" @checked(in_array($lead->id, (array) old('lead_ids')))><label class="visually-hidden" for="l-{{ $lead->id }}">Choisir {{ $lead->company_name }}</label></td>
                                        <td data-label="Entreprise">
                                            <a href="{{ route('dashboard.leads.show', $lead) }}" class="row-link">{{ $lead->company_name }}</a>
                                            <span class="cell-sub">{{ $categories[$lead->category] ?? $lead->category }}@if($lead->priority === 'high'), priorité haute @endif</span>
                                        </td>
                                        <td data-label="Téléphone" class="text-nowrap">{{ $lead->contact_phone }}@if(in_array($lead->id, $noAccount))<span class="cell-sub text-danger">Pas de WhatsApp à ce numéro</span>@endif</td>
                                        <td data-label="Étape"><span class="badge bg-{{ $lead->status_color }}">{{ $lead->status_label }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="form-check m-0">
                            <input class="form-check-input" type="checkbox" id="check-all" data-check-all="lead_ids[]">
                            <label class="form-check-label" for="check-all" data-check-count="lead_ids[]" data-none="Tout cocher" data-one="1 prospect coché" data-many="{n} prospects cochés">Tout cocher</label>
                        </div>
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#envoi"><i class="bi bi-send" aria-hidden="true"></i>Envoyer à la sélection</button>
                    </div>
                @endif
            </section>

            <section class="card" id="echanges">
                <div class="card-header"><h5><i class="bi bi-chat-left-text" aria-hidden="true"></i>Derniers échanges</h5></div>
                @if($recent->isEmpty())
                    <p class="card-body text-muted mb-0">Les messages envoyés et les réponses des prospects s’afficheront ici, et dans le journal de chaque prospect.</p>
                @else
                    <ul class="ledger">
                        @foreach($recent as $a)
                            @php $in = str_starts_with((string) $a->body, 'Reçu : '); $failed = $a->type === 'note'; @endphp
                            <li>
                                <span class="ledger-date">{{ $a->happened_at->isToday() ? $a->happened_at->format('H:i') : $a->happened_at->format('d/m') }}</span>
                                <span class="ledger-main">
                                    <span class="ledger-head"><b>@if($a->subject)<a href="{{ route('dashboard.leads.show', $a->subject) }}">{{ $a->subject->company_name }}</a>@else Prospect supprimé @endif</b>
                                        <span @class(['badge ms-1', 'bg-primary' => $in, 'bg-danger' => $failed, 'bg-secondary' => ! $in && ! $failed])>{{ $in ? 'Réponse' : ($failed ? 'Non envoyé' : 'Envoyé') }}</span></span>
                                    <span class="cell-sub">{{ Str::limit(Str::after((string) $a->body, ' : '), 160) }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div class="col-12 col-xl-4 d-grid gap-3 align-content-start">
            <section class="card" id="telephone">
                <div class="card-header"><h5><i class="bi bi-phone" aria-hidden="true"></i>Téléphone</h5></div>
                <div class="card-body d-grid gap-3">
                    @if($state === 'error')
                        <p class="mb-0">{{ $status['error'] }}</p>
                    @elseif($state === 'open')
                        <p class="mb-0"><span class="badge bg-success">Relié</span> {{ $phone($status['number'] ?? null) }}@if(!empty($status['name'])), {{ $status['name'] }}@endif</p>
                        <p class="text-muted mb-0">Les messages partent de ce numéro. Les réponses des prospects arrivent dans leur journal et sur votre téléphone en notification.</p>
                        <form action="{{ route('dashboard.whatsapp.unlink') }}" method="POST" data-confirm="Délier le téléphone ? Plus aucun message ne pourra partir d’ici avant de le relier à nouveau.">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-lg" aria-hidden="true"></i>Délier le téléphone</button>
                        </form>
                    @elseif(!empty($link['qr']))
                        <p class="mb-0">Sur votre téléphone, ouvrez WhatsApp, puis <b>Réglages</b>, <b>Appareils connectés</b>, <b>Connecter un appareil</b>, et scannez ce code.</p>
                        <img src="{{ $link['qr'] }}" alt="QR code à scanner avec WhatsApp" class="wa-qr" width="264" height="264">
                        <p class="form-text mb-0" data-wa-wait="{{ route('dashboard.whatsapp.state') }}" data-refresh="30">Le code change toutes les 30 secondes ; la page se met à jour quand le téléphone est relié.</p>
                    @elseif(!empty($link['code']))
                        <p class="mb-0">Sur votre téléphone, ouvrez WhatsApp, puis <b>Réglages</b>, <b>Appareils connectés</b>, <b>Connecter un appareil</b>, <b>Connecter avec le numéro de téléphone</b>, et tapez :</p>
                        <p class="wa-code" aria-label="Code : {{ implode(' ', str_split($link['code'])) }}">{{ substr($link['code'], 0, 4) }}-{{ substr($link['code'], 4) }}</p>
                        <p class="form-text mb-0" data-wa-wait="{{ route('dashboard.whatsapp.state') }}">La page se met à jour quand le téléphone est relié.</p>
                    @else
                        @if(!empty($link['error']))<div class="alert alert-danger mb-0">{{ $link['error'] }}</div>@endif
                        <p class="mb-0"><span class="badge bg-secondary">Pas relié</span> Reliez le téléphone qui porte votre numéro WhatsApp, comme pour WhatsApp Web.</p>
                        <a href="{{ route('dashboard.whatsapp', ['lier' => 1]) }}#telephone" class="btn btn-primary"><i class="bi bi-qr-code" aria-hidden="true"></i>Relier avec un QR code</a>
                        <form action="{{ route('dashboard.whatsapp') }}#telephone" method="GET" class="d-grid gap-2">
                            <input type="hidden" name="lier" value="1">
                            <label class="form-label mb-0" for="wa-number">Ou, depuis ce téléphone, avec un code</label>
                            <div class="d-flex gap-2">
                                <input class="form-control" id="wa-number" name="numero" inputmode="tel" placeholder="Votre numéro WhatsApp" required>
                                <button type="submit" class="btn btn-outline-secondary text-nowrap">Obtenir le code</button>
                            </div>
                        </form>
                    @endif
                </div>
            </section>

            <section class="card" id="assistant">
                <div class="card-header"><h5><i class="bi bi-robot" aria-hidden="true"></i>Assistant IA</h5></div>
                <div class="card-body d-grid gap-2">
                    <p class="mb-0">@if($assistantOn)<span class="badge bg-success">Actif</span> Il répond {{ App\Services\Assistant::hoursLabel() }}, heure du Cameroun.@else<span class="badge bg-secondary">Désactivé</span> Il ne répond à personne.@endif</p>
                    @if($waiting->isNotEmpty())
                        <p class="mb-0"><a href="{{ route('dashboard.assistant') }}">{{ $waiting->count() > 1 ? $waiting->count().' questions attendent votre réponse' : 'Une question attend votre réponse' }}</a></p>
                    @endif
                    <a href="{{ route('dashboard.conversations') }}" class="btn btn-outline-secondary"><i class="bi bi-chat-left-text" aria-hidden="true"></i>Voir les conversations</a>
                    <a href="{{ route('dashboard.assistant') }}" class="btn btn-outline-secondary"><i class="bi bi-sliders" aria-hidden="true"></i>Régler l’assistant</a>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-hourglass-split" aria-hidden="true"></i>Envois programmés</h5></div>
                <div class="card-body">
                    <p class="mb-1" data-wa-pending>
                        @if($pending['count'])
                            <b>{{ $pending['count'] }}</b> {{ $pending['count'] > 1 ? 'messages attendent leur tour ; le dernier part vers' : 'message attend son tour ; il part vers' }} {{ $pending['until']->format('H:i') }}.
                        @else
                            Aucun envoi en attente.
                        @endif
                    </p>
                    <p class="form-text mb-0">Un message part toutes les 40 à 90 secondes, {{ App\Services\Prospection::BATCH }} au plus par envoi : WhatsApp bloque les numéros qui écrivent à beaucoup d’inconnus d’un coup.</p>
                </div>
            </section>

            <section class="card" id="modeles">
                <div class="card-header"><h5><i class="bi bi-card-text" aria-hidden="true"></i>Message par secteur</h5></div>
                <div class="card-body d-grid gap-2">
                    <p class="form-text mt-0 mb-1">Le premier message de chaque secteur ; « {entreprise} » devient le nom du prospect. Vous pouvez aussi le modifier avant chaque envoi.</p>
                    @foreach($categories as $value => $label)
                        @php $custom = App\Models\Setting::get("whatsapp_template.$value") !== null; @endphp
                        <details class="template" @if($errors->has('text') && old('category') === $value) open @endif>
                            <summary>{{ $label }}@if($custom) <span class="badge bg-secondary">modifié</span>@endif</summary>
                            <form action="{{ route('dashboard.whatsapp.template', $value) }}" method="POST" class="d-grid gap-2 pt-2">
                                @csrf @method('PUT')
                                <input type="hidden" name="category" value="{{ $value }}">
                                <label class="visually-hidden" for="t-{{ $value }}">Message pour : {{ $label }}</label>
                                <textarea class="form-control" id="t-{{ $value }}" name="text" rows="6" maxlength="2000">{{ App\Services\Prospection::template($value) }}</textarea>
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <span class="form-text m-0">Videz le champ pour revenir au message de départ.</span>
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Enregistrer</button>
                                </div>
                            </form>
                        </details>
                    @endforeach
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-stars" aria-hidden="true"></i>Rédaction par l’IA</h5></div>
                <div class="card-body">
                    @if($ai)
                        <p class="mb-0">Active : l’IA peut écrire un message adapté à chaque prospect, à partir de son secteur et de sa description.</p>
                    @else
                        <p class="mb-0">Désactivée. Ajoutez une clé Gemini (<code>GEMINI_API_KEY</code>) dans le fichier .env du serveur pour qu’elle écrive un message adapté à chaque prospect. En attendant, c’est le message du secteur qui part.</p>
                    @endif
                </div>
            </section>
        </div>
    </div>

    @if($toContact->isNotEmpty())
        <x-admin.modal id="envoi" title="Envoyer à la sélection">
            <form action="{{ route('dashboard.whatsapp.batch') }}" method="POST" id="envoi-groupe">
                @csrf
                <div class="modal-body d-grid gap-3">
                    @if($state !== 'open')
                        <div class="alert alert-warning mb-0">Le téléphone n’est pas relié : reliez-le d’abord, dans la carte « Téléphone ».</div>
                    @endif
                    <fieldset>
                        <legend class="form-label">Quel message ?</legend>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="mode" id="mode-modele" value="modele" checked>
                            <label class="form-check-label" for="mode-modele">Le message du secteur de chaque prospect</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="mode" id="mode-ia" value="ia" @disabled(! $ai)>
                            <label class="form-check-label" for="mode-ia">Un message écrit par l’IA pour chacun @unless($ai)<span class="text-muted">(clé Gemini à ajouter)</span>@endunless</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="mode" id="mode-conversation" value="conversation" @disabled(! $assistantOn)>
                            <label class="form-check-label" for="mode-conversation">L’accroche {{ Str::limit(App\Services\Assistant::openerLabel(), 90) }}, puis l’assistant mène la conversation @unless($assistantOn)<span class="text-muted">(assistant à activer)</span>@endunless</label>
                        </div>
                    </fieldset>
                    <p class="form-text m-0">Les messages partent un par un, toutes les 40 à 90 secondes, même si vous fermez cette page. Chacun s’inscrit dans le journal du prospect, avec une relance prévue 3 jours après.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary" @disabled($state !== 'open')><i class="bi bi-send" aria-hidden="true"></i>Programmer l’envoi</button>
                </div>
            </form>
        </x-admin.modal>
    @endif
@endsection
