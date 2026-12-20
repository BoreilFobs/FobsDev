@extends('dashboard.layout')

@section('title', 'Messages')
@section('page-title', 'Messages')

@section('content')
    <x-admin.page-head title="Messages" subtitle="Envoyés depuis le formulaire de contact du site.">
        <x-slot:meta>
            @if($newCount > 0)
                <span class="badge bg-primary mt-2">{{ $newCount }} non {{ $newCount > 1 ? 'lus' : 'lu' }}</span>
            @endif
        </x-slot:meta>
    </x-admin.page-head>

    <nav class="segmented mb-2" aria-label="Tri des messages">
        <a href="{{ route('dashboard.contacts.index') }}" class="btn btn-sm" @unless($other) aria-current="page" @endunless>Importants ({{ $counts['important'] }})</a>
        <a href="{{ route('dashboard.contacts.index', ['tri' => 'autres']) }}" class="btn btn-sm" @if($other) aria-current="page" @endif>Non importants ({{ $counts['other'] }})</a>
    </nav>
    <form action="{{ route('dashboard.contacts.index') }}" method="GET" class="msg-search" role="search">
        @if($other)<input type="hidden" name="tri" value="autres">@endif
        <label class="visually-hidden" for="m-search">Rechercher un message</label>
        <input type="search" class="form-control" id="m-search" name="q" value="{{ $search }}" placeholder="Nom, adresse ou mot du message">
        <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search" aria-hidden="true"></i>Rechercher</button>
    </form>
    <p class="small text-muted mb-3">
        @if($other)
            Écartés par le filtre : robots, publicité, arnaques, adresses qui ne peuvent pas recevoir d’e-mail. Ils ne déclenchent pas de notification. Un coup d’œil de temps en temps suffit.
            @if($counts['other'])
                <form action="{{ route('dashboard.contacts.destroyOther') }}" method="POST" class="d-inline" data-confirm="Supprimer définitivement les {{ $counts['other'] }} messages non importants ?">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger ms-1"><i class="bi bi-trash" aria-hidden="true"></i>Tout supprimer ({{ $counts['other'] }})</button>
                </form>
            @endif
        @else
            Les messages qui ressemblent à de vrais contacts. Le reste est dans « Non importants ».
        @endif
    </p>

    <section class="card">
        @if($contacts->isEmpty())
            <x-admin.empty icon="envelope-open" :text="$other ? 'Aucun message écarté.' : 'Aucun message important pour l’instant.'" />
        @else
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-cards">
                        <thead>
                            <tr>
                                <th scope="col">De</th>
                                <th scope="col">Message</th>
                                <th scope="col">Statut</th>
                                <th scope="col">Reçu</th>
                                <th scope="col"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($contacts as $contact)
                                <tr @class(['row-new' => $contact->status === 'nouveau'])>
                                    <td data-label="De">
                                        <a href="{{ route('dashboard.contacts.show', $contact) }}" class="row-link">{{ $contact->name }}</a>
                                        <span class="cell-sub">{{ $contact->email }}</span>
                                    </td>
                                    <td data-label="Message" class="cell-message">
                                        <b class="fw-semibold">{{ Str::limit($contact->subject, 60) }}</b>
                                        <span class="cell-sub">{{ Str::limit($contact->message, 90) }}</span>
                                        @if($contact->flags)
                                            <span class="chips mt-1">
                                                @foreach($contact->flags as $flag)
                                                    <span class="badge bg-secondary">{{ \App\Services\MessageFilter::LABELS[$flag] ?? $flag }}</span>
                                                @endforeach
                                            </span>
                                        @endif
                                    </td>
                                    <td data-label="Statut"><span class="badge bg-{{ $contact->status_color }}">{{ $contact->status_label }}</span></td>
                                    <td data-label="Reçu" class="text-nowrap">
                                        {{ $contact->created_at->format('d/m/Y H:i') }}
                                        <span class="cell-sub">{{ $contact->created_at->diffForHumans() }}</span>
                                    </td>
                                    <td class="cell-actions text-end">
                                        <div class="btn-group">
                                            <a href="{{ route('dashboard.contacts.show', $contact) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-envelope-open" aria-hidden="true"></i>Lire</a>
                                            <form action="{{ route('dashboard.contacts.destroy', $contact) }}" method="POST" data-confirm="Supprimer le message de {{ $contact->name }} ?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Supprimer le message de {{ $contact->name }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <x-admin.pager :items="$contacts" />
        @endif
    </section>
@endsection
