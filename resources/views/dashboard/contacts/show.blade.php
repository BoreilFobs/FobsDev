@extends('dashboard.layout')

@section('title', 'Message de '.$contact->name)
@section('page-title', 'Messages')

@section('content')
    <x-admin.page-head :title="$contact->subject" :subtitle="'De '.$contact->name.', le '.$contact->created_at->format('d/m/Y à H:i')" :back="route('dashboard.contacts.index', $contact->flags ? ['tri' => 'autres'] : [])">
        <x-slot:meta>
            <div class="chips mt-2"><span class="badge bg-{{ $contact->status_color }}">{{ $contact->status_label }}</span></div>
        </x-slot:meta>
        <x-slot:actions>
            <a href="mailto:{{ $contact->email }}?subject={{ rawurlencode('Re: '.$contact->subject) }}" class="btn btn-primary"><i class="bi bi-reply" aria-hidden="true"></i>Répondre par e-mail</a>
            <form action="{{ route('dashboard.contacts.replied', $contact) }}" method="POST">
                @csrf @method('PATCH')
                <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-{{ $contact->status === 'repondu' ? 'arrow-counterclockwise' : 'check2-all' }}" aria-hidden="true"></i>{{ $contact->status === 'repondu' ? 'Marquer non répondu' : 'Marquer comme répondu' }}</button>
            </form>
            <a href="{{ route('dashboard.leads.create', ['company_name' => $contact->name, 'contact_person' => $contact->name, 'contact_email' => $contact->email, 'description' => Str::limit($contact->subject."\n\n".$contact->message, 1500)]) }}" class="btn btn-outline-secondary"><i class="bi bi-crosshair" aria-hidden="true"></i>Suivre comme prospect</a>
        </x-slot:actions>
    </x-admin.page-head>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-chat-left-text" aria-hidden="true"></i>Message</h5></div>
                <div class="card-body">
                    <p class="prose fs-5 mb-0">{{ $contact->message }}</p>
                </div>
            </section>
        </div>
        <div class="col-12 col-lg-4 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-person" aria-hidden="true"></i>Expéditeur</h5></div>
                <div class="card-body">
                    <dl class="details">
                        <dt>Nom</dt><dd>{{ $contact->name }}</dd>
                        <dt>E-mail</dt><dd><a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a></dd>
                        <dt>Reçu</dt><dd>{{ $contact->created_at->diffForHumans() }}</dd>
                        @if($contact->read_at)<dt>Lu le</dt><dd>{{ $contact->read_at->format('d/m/Y à H:i') }}</dd>@endif
                    </dl>
                </div>
            </section>
            @if($contact->flags)
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-funnel" aria-hidden="true"></i>Classé non important</h5></div>
                    <div class="card-body">
                        <ul class="mb-0 ps-3">
                            @foreach($contact->flags as $flag)
                                <li>{{ \App\Services\MessageFilter::LABELS[$flag] ?? $flag }}</li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif
            <form action="{{ route('dashboard.contacts.destroy', $contact) }}" method="POST" data-confirm="Supprimer définitivement ce message ?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer le message</button>
            </form>
        </div>
    </div>
@endsection
