@extends('dashboard.layout')

@section('title', 'Messages')
@section('page-title', 'Messages')

@section('content')
    <x-admin.page-head title="Messages" subtitle="Envoyés depuis le formulaire de contact du site.">
        <x-slot:meta>
            @if($newCount > 0)
                <span class="badge bg-accent mt-2">{{ $newCount }} non {{ $newCount > 1 ? 'lus' : 'lu' }}</span>
            @endif
        </x-slot:meta>
    </x-admin.page-head>

    <section class="card">
        @if($contacts->isEmpty())
            <x-admin.empty icon="envelope-open" text="Aucun message reçu pour l’instant." />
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
                                        <a href="{{ route('dashboard.contacts.show', $contact) }}" class="link-light fw-semibold text-decoration-none">{{ $contact->name }}</a>
                                        <span class="cell-sub">{{ $contact->email }}</span>
                                    </td>
                                    <td data-label="Message" class="cell-message">
                                        <b class="fw-semibold">{{ Str::limit($contact->subject, 60) }}</b>
                                        <span class="cell-sub">{{ Str::limit($contact->message, 90) }}</span>
                                    </td>
                                    <td data-label="Statut"><span class="badge bg-{{ $contact->status_color }}">{{ $contact->status_label }}</span></td>
                                    <td data-label="Reçu" class="text-nowrap">
                                        {{ $contact->created_at->format('d/m/Y H:i') }}
                                        <span class="cell-sub">{{ $contact->created_at->diffForHumans() }}</span>
                                    </td>
                                    <td class="cell-actions text-end">
                                        <div class="btn-group">
                                            <a href="{{ route('dashboard.contacts.show', $contact) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-envelope-open" aria-hidden="true"></i>Lire</a>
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
