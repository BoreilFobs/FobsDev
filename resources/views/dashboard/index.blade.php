@extends('dashboard.layout')

@section('title', 'Aujourd’hui')
@section('page-title', 'Aujourd’hui')

@section('content')
    <x-admin.page-head :title="'Bonjour, '.(auth()->user()->name ?? 'Admin')" :subtitle="ucfirst(now()->locale('fr')->isoFormat('dddd D MMMM YYYY'))">
        <x-slot:actions>
            <a href="{{ route('dashboard.leads.create') }}" class="btn btn-outline-secondary"><i class="bi bi-crosshair" aria-hidden="true"></i>Nouveau prospect</a>
            <a href="{{ route('dashboard.projects.create') }}" class="btn btn-outline-secondary"><i class="bi bi-briefcase" aria-hidden="true"></i>Nouveau projet</a>
        </x-slot:actions>
    </x-admin.page-head>

    <section class="card mb-3">
        <div class="card-body">
            <x-admin.task-add :subjects="$subjects" :due="today()->toDateString()" />
        </div>
    </section>

    <div class="row g-3">
        <div class="col-12 col-xl-7 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header">
                    <h5><i class="bi bi-list-check" aria-hidden="true"></i>À faire aujourd’hui</h5>
                    <a href="{{ route('dashboard.tasks.index') }}" class="btn btn-sm btn-outline-secondary">Toutes les tâches</a>
                </div>
                @if($now->isEmpty())
                    <x-admin.empty icon="check2-circle" text="Rien en retard, rien de prévu aujourd’hui." />
                @else
                    <ul class="tasks">
                        @foreach($now as $item)
                            @if($item['kind'] === 'task')<x-admin.task :task="$item['model']" />@else @include('dashboard.partials.follow-up', ['lead' => $item['model']])@endif
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-calendar-week" aria-hidden="true"></i>Les 7 prochains jours</h5></div>
                @if($later->isEmpty())
                    <x-admin.empty icon="calendar" text="Rien de prévu cette semaine." />
                @else
                    <ul class="tasks">
                        @foreach($later as $item)
                            @if($item['kind'] === 'task')<x-admin.task :task="$item['model']" />@else @include('dashboard.partials.follow-up', ['lead' => $item['model']])@endif
                        @endforeach
                    </ul>
                @endif
                @if($someday)
                    <p class="card-foot"><a href="{{ route('dashboard.tasks.index', ['vue' => 'date']) }}#sans-date">{{ $someday }} {{ $someday > 1 ? 'tâches' : 'tâche' }} sans date</a></p>
                @endif
            </section>
        </div>

        <div class="col-12 col-xl-5 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-inbox" aria-hidden="true"></i>À traiter</h5></div>
                @if($newQuotes->isEmpty() && $newMessages->isEmpty())
                    <x-admin.empty icon="inbox" text="Aucun nouveau devis ni message." />
                @else
                    @foreach($newQuotes as $quote)
                        <a href="{{ route('dashboard.quotes.show', $quote) }}" class="feed-item is-new">
                            <span class="feed-main"><b>{{ $quote->full_name }}</b><span class="cell-sub">Devis : {{ $quote->project_type_label }}</span></span>
                            <span class="feed-end"><span class="cell-sub">{{ $quote->created_at->diffForHumans() }}</span></span>
                        </a>
                    @endforeach
                    @foreach($newMessages as $contact)
                        <a href="{{ route('dashboard.contacts.show', $contact) }}" class="feed-item is-new">
                            <span class="feed-main"><b>{{ $contact->name }}</b><span class="cell-sub">Message : {{ Str::limit($contact->subject, 60) }}</span></span>
                            <span class="feed-end"><span class="cell-sub">{{ $contact->created_at->diffForHumans() }}</span></span>
                        </a>
                    @endforeach
                @endif
            </section>

            <section class="card">
                <div class="card-header">
                    <h5><i class="bi bi-cash-coin" aria-hidden="true"></i>Ce mois-ci</h5>
                    <a href="{{ route('dashboard.accounting.index') }}" class="btn btn-sm btn-outline-secondary">Comptabilité</a>
                </div>
                <div class="card-body">
                    <dl class="money-sum">
                        <div><dt>Encaissé</dt><dd class="is-in">{{ money($income) }}</dd></div>
                        <div><dt>Dépensé</dt><dd class="is-out">{{ money($spent) }}</dd></div>
                        <div><dt>Résultat</dt><dd>{{ money($income - $spent) }}</dd></div>
                        <div><dt>Reste à encaisser</dt><dd>{{ money($toReceive) }}</dd></div>
                    </dl>
                </div>
            </section>

            @if($deliveries->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-truck" aria-hidden="true"></i>Livraisons des 2 prochaines semaines</h5></div>
                    @foreach($deliveries as $project)
                        <a href="{{ route('dashboard.projects.show', $project) }}" @class(['feed-item', 'is-late' => $project->due_on->lt(today())])>
                            <span class="feed-main"><b>{{ $project->title }}</b><span class="cell-sub">{{ $project->client_label }}</span></span>
                            <span class="feed-end"><span class="task-due">{{ day_label($project->due_on) }}</span></span>
                        </a>
                    @endforeach
                </section>
            @endif
        </div>
    </div>
@endsection
