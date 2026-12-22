@extends('dashboard.layout')

@section('title', 'Conversations')
@section('page-title', 'Conversations')

@php
    $states = ['ia' => ['L’IA répond', 'success'], 'attente' => ['Question pour vous', 'primary'], 'vous' => ['Vous répondez', 'secondary']];
    $selected = request()->filled('lead');
    // [kind, who, text] for one journal line
    $parse = function (App\Models\Activity $a) {
        foreach ([
            'Reçu : ' => ['in', null],
            'Envoyé par l’assistant : ' => ['out', 'IA'],
            App\Services\Assistant::FOLLOW_UP => ['out', 'IA, relance'],
            'Envoyé par vous : ' => ['out', 'Vous, depuis le téléphone'],
            'Envoyé : ' => ['out', 'Vous'],
            'Question à Boreil : ' => ['note', 'L’IA vous a demandé : '],
            'Réponse de Boreil : ' => ['note', 'Vous avez répondu : '],
            'Passé à Boreil : ' => ['note', 'L’IA vous a passé la main : '],
            'Assistant en pause : ' => ['note', 'L’IA ne répond plus : '],
            'Étiquettes ajoutées par l’assistant : ' => ['note', 'Étiquettes ajoutées : '],
            App\Http\Controllers\WhatsAppController::FAILED => ['failed', 'Non envoyé : '],
        ] as $prefix => [$kind, $who]) {
            if (str_starts_with($a->body, $prefix)) {
                return [$kind, $who, mb_substr($a->body, mb_strlen($prefix))];
            }
        }

        return ['out', 'Vous', $a->body];
    };
    $day = fn ($d) => $d->isToday() ? 'Aujourd’hui' : ($d->isYesterday() ? 'Hier' : ucfirst($d->locale('fr')->isoFormat('dddd D MMMM')));
@endphp

@section('content')
    <x-admin.page-head title="Conversations" subtitle="Vos discussions WhatsApp avec les prospects : ce que l’IA a écrit, ce qu’elle vous a demandé, et qui répond maintenant." />

    <nav @class(['chips mb-3', 'd-none d-lg-flex' => $selected]) aria-label="Filtrer les conversations">
        <a href="{{ route('dashboard.conversations') }}" @class(['btn btn-sm', 'btn-primary' => ! $filter, 'btn-outline-secondary' => $filter]) @if(! $filter) aria-current="page" @endif>Toutes ({{ $total }})</a>
        @foreach($states as $key => [$label])
            <a href="{{ route('dashboard.conversations', ['filtre' => $key]) }}" @class(['btn btn-sm', 'btn-primary' => $filter === $key, 'btn-outline-secondary' => $filter !== $key]) @if($filter === $key) aria-current="page" @endif>{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
        @endforeach
    </nav>

    <div class="row g-3">
        <div @class(['col-12 col-lg-4', 'd-none d-lg-block' => $selected])>
            <section class="card" id="conversations-list">
                @if($leads->isEmpty())
                    <x-admin.empty icon="chat" :text="$filter ? 'Aucune conversation dans ce groupe.' : 'Aucune conversation pour l’instant : elles arrivent ici dès qu’un prospect écrit ou reçoit un message.'" />
                @else
                    <ul class="convo-list list-unstyled mb-0">
                        @foreach($leads as $l)
                            @php
                                $m = $lastMessages[$l->id] ?? null;
                                [$kind, $who, $text] = $m ? $parse($m) : ['in', null, ''];
                                [$label, $color] = $states[$state($l)];
                            @endphp
                            <li>
                                <a href="{{ route('dashboard.conversations', array_filter(['lead' => $l->id, 'filtre' => $filter])) }}" @class(['convo-item', 'active' => $current?->id === $l->id]) @if($current?->id === $l->id) aria-current="true" @endif>
                                    <span class="convo-top"><b>{{ $l->company_name }}</b>@if($m)<time datetime="{{ $m->happened_at->toIso8601String() }}">{{ $m->happened_at->isToday() ? $m->happened_at->format('H:i') : $m->happened_at->format('d/m') }}</time>@endif</span>
                                    <span class="convo-last">{{ $kind === 'out' ? (str_starts_with((string) $who, 'IA') ? 'IA : ' : 'Vous : ') : '' }}{{ $text }}</span>
                                    <span class="badge bg-{{ $color }}">{{ $label }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        @if($current)
            <div @class(['col-12 col-lg-8', 'd-none d-lg-block' => ! $selected])>
                <section class="card">
                    {{-- refreshed live when a message comes or goes; the reply form below is left alone so a draft survives --}}
                    <div id="conversation-thread">
                    @php
                        [$label, $color] = $states[$state($current)];
                    @endphp
                    <div class="card-header">
                        <div class="convo-head">
                            <a href="{{ route('dashboard.conversations', array_filter(['filtre' => $filter])) }}" class="btn btn-sm btn-outline-secondary d-lg-none" aria-label="Toutes les conversations"><i class="bi bi-arrow-left" aria-hidden="true"></i></a>
                            <div>
                                <h5>{{ $current->company_name }} <span class="badge bg-{{ $color }}">{{ $label }}</span></h5>
                                <p class="convo-meta">{{ $current->contact_phone }}@if($current->description), {{ Str::limit($current->description, 90) }}@endif</p>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ route('dashboard.leads.show', $current) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-vcard" aria-hidden="true"></i>Fiche</a>
                            <form action="{{ route('dashboard.leads.assistant', $current) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="on" value="{{ $current->assistant ? 0 : 1 }}">
                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-{{ $current->assistant ? 'pause' : 'play' }}" aria-hidden="true"></i>{{ $current->assistant ? 'Arrêter l’IA' : 'Laisser l’IA répondre' }}</button>
                            </form>
                        </div>
                        @if($current->tags)
                            <div class="chips w-100">@foreach($current->tags as $tag)<span class="badge bg-secondary">{{ $tag }}</span>@endforeach</div>
                        @endif
                        @error('assistant')<p class="text-danger small w-100 mb-0">{{ $message }}</p>@enderror
                    </div>

                    <div class="chat" data-chat>
                        @php
                            $lastDay = null;
                        @endphp
                        @forelse($thread as $a)
                            @php
                                [$kind, $who, $text] = $parse($a);
                            @endphp
                            @if($lastDay !== $a->happened_at->toDateString())
                                @php
                                    $lastDay = $a->happened_at->toDateString();
                                @endphp
                                <p class="chat-day">{{ $day($a->happened_at) }}</p>
                            @endif
                            @if($kind === 'in' || $kind === 'out')
                                {{-- on one line: the bubble keeps the message's own line breaks --}}
                                <div @class(['msg', 'out' => $kind === 'out'])>{{ $text }}<small>{{ $who ? $who.', ' : '' }}{{ $a->happened_at->format('H:i') }}</small></div>
                            @else
                                <p @class(['chat-note', 'is-failed' => $kind === 'failed'])>{{ $who }}{{ $text }}</p>
                            @endif
                        @empty
                            <p class="chat-note">Aucun message pour l’instant.</p>
                        @endforelse
                    </div>

                    @if($current->assistant_question)
                        <div class="alert alert-info mx-3 mb-3 py-2"><i class="bi bi-question-circle" aria-hidden="true"></i><p class="m-0">L’IA vous a posé une question et continue la conversation en attendant. Répondez à son message sur votre numéro personnel, ou commencez par #{{ $current->id }}.</p></div>
                    @endif
                    </div>
                    <form action="{{ route('dashboard.leads.whatsapp', $current) }}" method="POST" class="card-body border-top d-flex gap-2 align-items-end">
                        @csrf
                        <div class="flex-grow-1">
                            <label for="reply" class="visually-hidden">Votre message</label>
                            <textarea class="form-control @error('wa_text') is-invalid @enderror" id="reply" name="wa_text" rows="2" maxlength="4000" placeholder="Écrire vous-même" required>{{ old('wa_text') }}</textarea>
                            @error('wa_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i>Envoyer</button>
                    </form>
                </section>
            </div>
        @endif
    </div>
@endsection
