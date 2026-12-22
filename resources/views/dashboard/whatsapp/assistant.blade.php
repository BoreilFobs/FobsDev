@extends('dashboard.layout')

@section('title', 'Assistant IA')
@section('page-title', 'Assistant IA')

@php
    $ai = App\Services\Prospection::aiAvailable();
    $on = App\Services\Assistant::enabled();
    $owner = App\Services\Assistant::ownerPhone();
    [$opens, $closes] = App\Services\Assistant::hours();
    $followUps = App\Services\Assistant::followUps();
    $tags = App\Services\Assistant::tags();
@endphp

@section('content')
    <x-admin.page-head title="Assistant IA" subtitle="Il répond sur WhatsApp en votre nom et vous écrit sur votre numéro personnel quand il a besoin de vous." />

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <section class="card">
                <div class="card-header">
                    <h5><i class="bi bi-sliders" aria-hidden="true"></i>Réglages</h5>
                    @if($on)<span class="badge bg-success">Actif</span>@else<span class="badge bg-secondary">Désactivé</span>@endif
                </div>
                <form action="{{ route('dashboard.assistant.update') }}" method="POST" class="card-body d-grid gap-4">
                    @csrf
                    @method('PUT')

                    <fieldset class="d-grid gap-2">
                        <legend class="form-label h6 mb-1">Réponses automatiques</legend>
                        <div class="form-check form-switch m-0">
                            <input type="hidden" name="enabled" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="as-on" name="enabled" value="1" @checked(old('enabled', $on ? '1' : '0') === '1') @disabled(! $ai)>
                            <label class="form-check-label" for="as-on">Répondre automatiquement @unless($ai)<span class="text-muted">(clé Gemini à ajouter)</span>@endunless</label>
                        </div>
                        <p class="form-text m-0">Désactivé, il ne répond à personne : les messages arrivent dans le journal des prospects et vous répondez vous-même.</p>
                        <div class="form-check form-switch m-0 mt-1">
                            <input type="hidden" name="ads" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="as-ads" name="ads" value="1" @checked(old('ads', App\Services\Assistant::forAds() ? '1' : '0') === '1')>
                            <label class="form-check-label" for="as-ads">Répondre aux nouveaux contacts de la publicité Facebook</label>
                        </div>
                        <p class="form-text m-0">Ils deviennent des prospects dans tous les cas. Sur la fiche d’un prospect, vous l’arrêtez ou le relancez pour lui seul.</p>
                        <div class="form-check form-switch m-0 mt-1">
                            <input type="hidden" name="others" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="as-others" name="others" value="1" @checked(old('others', App\Services\Assistant::forOthers() ? '1' : '0') === '1')>
                            <label class="form-check-label" for="as-others">Répondre aux autres nouveaux contacts</label>
                        </div>
                        <p class="form-text m-0">Ceux qui écrivent au numéro sans passer par la publicité : le bouton WhatsApp du site, un numéro partagé. Sauf les personnes à qui vous avez déjà écrit depuis ce numéro, et les groupes.</p>
                        <p class="form-label h6 mb-0 mt-2" id="as-hours">Heures de réponse, heure du Cameroun</p>
                        <div class="d-flex align-items-center gap-2" role="group" aria-labelledby="as-hours">
                            <label for="as-opens">De</label>
                            <select class="form-select w-auto" id="as-opens" name="opens">
                                @foreach(range(0, 23) as $h)<option value="{{ $h }}" @selected((int) old('opens', $opens) === $h)>{{ $h }} h</option>@endforeach
                            </select>
                            <label for="as-closes">à</label>
                            <select class="form-select w-auto @error('closes') is-invalid @enderror" id="as-closes" name="closes">
                                @foreach(range(1, 24) as $h)<option value="{{ $h }}" @selected((int) old('closes', $closes) === $h)>{{ $h }} h</option>@endforeach
                            </select>
                        </div>
                        @error('closes')<p class="text-danger small m-0">{{ $message }}</p>@enderror
                        <p class="form-text m-0">En dehors de ces heures, il répond à l’ouverture. Pendant ces heures, le numéro apparaît en ligne : les messages arrivent avec deux coches, et passent en bleu quand il répond.</p>
                    </fieldset>

                    <fieldset class="d-grid gap-2">
                        <legend class="form-label h6 mb-1">Relances</legend>
                        <div class="form-check form-switch m-0">
                            <input type="hidden" name="followups" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="as-followups" name="followups" value="1" @checked(old('followups', $followUps ? '1' : '0') === '1')>
                            <label class="form-check-label" for="as-followups">Relancer les prospects qui ne répondent plus</label>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <label for="as-fu-hours">Une première fois après</label>
                            <select class="form-select w-auto" id="as-fu-hours" name="followup_hours">
                                @foreach(App\Services\Assistant::FOLLOW_UP_HOURS as $h)<option value="{{ $h }}" @selected((int) old('followup_hours', $followUps[0] ?? 4) === $h)>{{ $h }} h</option>@endforeach
                            </select>
                            <label for="as-fu-days">de silence, puis une dernière fois</label>
                            <select class="form-select w-auto" id="as-fu-days" name="followup_days">
                                @foreach(App\Services\Assistant::FOLLOW_UP_DAYS as $d)<option value="{{ $d }}" @selected((int) old('followup_days', $followUps[1] ?? 3) === $d)>{{ $d }} jours</option>@endforeach
                            </select>
                            <span>plus tard.</span>
                        </div>
                        <p class="form-text m-0">Seulement quand c’est lui qui a écrit le dernier message, et pendant ses heures. Il demande en douceur si le prospect a pu y réfléchir, puis s’il est toujours intéressé. Une réponse du prospect, ou un message de vous, annule la relance.</p>
                    </fieldset>

                    <div class="d-grid gap-2">
                        <label class="form-label h6 mb-0" for="as-owner">Votre numéro personnel</label>
                        <input class="form-control @error('owner_phone') is-invalid @enderror" id="as-owner" name="owner_phone" inputmode="tel" autocomplete="tel" placeholder="Pas celui relié à fobs.dev" value="{{ old('owner_phone', $owner ? App\Services\WhatsApp::pretty($owner) : '') }}">
                        @error('owner_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <p class="form-text m-0">Il vous y écrit quand il lui manque une information. Répondez à son message, il s’en sert ; répondez «&nbsp;stop&nbsp;» pour reprendre la conversation vous-même.</p>
                    </div>

                    <div class="d-grid gap-2">
                        <label class="form-label h6 mb-0" for="as-notes">Ce qu’il doit savoir</label>
                        <textarea class="form-control @error('notes') is-invalid @enderror" id="as-notes" name="notes" rows="5" maxlength="3000" placeholder="Par exemple : le paiement se fait en deux fois. Je ne crée pas de logos. Je suis absent du 24 au 26 décembre.">{{ old('notes', App\Services\Assistant::notes()) }}</textarea>
                        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <p class="form-text m-0">Des faits et des consignes, en phrases simples. Ils passent avant ses propres règles ; ce qui n’y est pas, il vous le demande.</p>
                    </div>

                    <div class="d-grid gap-2">
                        <label class="form-label h6 mb-0" for="as-opener">Message d’accroche</label>
                        <textarea class="form-control" id="as-opener" name="opener" rows="2" maxlength="1000">{{ old('opener', App\Services\Assistant::opener()) }}</textarea>
                        <p class="form-text m-0">Le début d’une discussion lancée avec l’IA (sur la fiche d’un prospect ou dans « Envoyer à la sélection »). Chaque ligne part en message séparé ; «&nbsp;{entreprise}&nbsp;» devient le nom du prospect. Videz le champ pour revenir au message de départ.</p>
                    </div>

                    <div class="d-grid gap-2">
                        <label class="form-label h6 mb-0" for="as-tags">Étiquettes</label>
                        <textarea class="form-control" id="as-tags" name="tags" rows="{{ max(4, count($tags) + 1) }}" maxlength="2000">{{ old('tags', implode("\n", $tags)) }}</textarea>
                        <p class="form-text m-0">Une par ligne. Il pose sur le prospect celles que la conversation montre ; vous en ajoutez ou en retirez sur sa fiche, et vous filtrez la liste des prospects avec. Videz le champ et il n’en pose plus.</p>
                    </div>

                    <div><button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>Enregistrer</button></div>
                </form>
            </section>
        </div>

        <div class="col-12 col-lg-5 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header">
                    <h5><i class="bi bi-question-circle" aria-hidden="true"></i>Questions pour vous</h5>
                    @if($waiting->isNotEmpty())<span class="badge bg-primary">{{ $waiting->count() }}</span>@endif
                </div>
                @if($waiting->isEmpty())
                    <x-admin.empty icon="check2-circle" text="Aucune question en attente." />
                @else
                    <ul class="list-unstyled card-body d-grid gap-3 mb-0">
                        @foreach($waiting as $w)
                            <li>
                                <a href="{{ route('dashboard.conversations', ['lead' => $w->id]) }}" class="fw-semibold">{{ $w->company_name }}</a>
                                <span class="text-muted small">{{ $w->assistant_asked_at?->diffForHumans() }}</span>
                                <p class="mb-0" style="white-space: pre-line">#{{ $w->id }} : {{ $w->assistant_question }}</p>
                            </li>
                        @endforeach
                    </ul>
                    <p class="form-text card-body pt-0 m-0">Répondez à son message sur votre numéro personnel, ou commencez par le numéro du prospect (#12). En attendant, il continue la conversation.</p>
                @endif
            </section>

            <section class="card">
                <div class="card-header">
                    <h5><i class="bi bi-chat-dots" aria-hidden="true"></i>Il répond à</h5>
                    <a href="{{ route('dashboard.conversations') }}" class="btn btn-sm btn-outline-secondary ms-auto">Voir les conversations</a>
                    @if($answering->isNotEmpty())<span class="badge bg-secondary">{{ $answering->count() }}</span>@endif
                </div>
                @if($answering->isEmpty())
                    <x-admin.empty icon="chat" text="Il ne répond à aucun prospect pour l’instant." />
                @else
                    <ul class="list-unstyled card-body d-grid gap-3 mb-0">
                        @foreach($answering as $l)
                            <li class="d-flex align-items-start justify-content-between gap-2">
                                <div>
                                    <a href="{{ route('dashboard.conversations', ['lead' => $l->id]) }}" class="fw-semibold">{{ $l->company_name }}</a>
                                    @if($l->tags)<div class="chips mt-1">@foreach($l->tags as $tag)<span class="badge bg-secondary">{{ $tag }}</span>@endforeach</div>@endif
                                </div>
                                <form action="{{ route('dashboard.leads.assistant', $l) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="on" value="0">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap" aria-label="Arrêter l’assistant pour {{ $l->company_name }}"><i class="bi bi-pause" aria-hidden="true"></i>Arrêter</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
@endsection
