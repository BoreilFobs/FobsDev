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

    @php
        $short = $months->map(fn ($m) => $m->isoFormat('MMM'))->all();
        $long = $months->map(fn ($m) => ucfirst($m->isoFormat('MMMM YYYY')))->all();
        $result = array_map(fn ($in, $out) => $in - $out, $income, $spent);
        $previous = ucfirst($months[10]->isoFormat('MMMM'));
        $thisMonth = $months[11]->isoFormat('MMMM');
        $period = 'de '.$months[0]->isoFormat('MMMM YYYY').' à '.$months[11]->isoFormat('MMMM YYYY');
    @endphp

    <div class="stats">
        <x-admin.stat icon="arrow-down-left" :label="'Encaissé en '.$thisMonth" :value="money($income[11])" :sub="$previous.' : '.money($income[10])" :spark="$income" :href="route('dashboard.accounting.index')" />
        <x-admin.stat icon="arrow-up-right" :label="'Dépensé en '.$thisMonth" :value="money($spent[11])" :sub="$previous.' : '.money($spent[10])" :spark="$spent" :href="route('dashboard.accounting.index')" />
        <x-admin.stat icon="calculator" label="Résultat du mois" :value="money($result[11])" :sub="$previous.' : '.money($result[10])" :spark="$result" />
        <x-admin.stat icon="hourglass-split" label="Reste à encaisser" :value="money($toReceive)" sub="Sur tous les projets" :href="route('dashboard.projects.index')" />
    </div>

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

    <h3 class="section-title">Tendances sur 12 mois</h3>
    <div class="chart-grid">
        <x-admin.chart title="Encaissé et dépensé" icon="cash-coin" :labels="$short" :full="$long" :summary="'Encaissé et dépensé par mois, '.$period.'.'"
            :series="[['name' => 'Encaissé', 'values' => $income, 'color' => 1], ['name' => 'Dépensé', 'values' => $spent, 'color' => 2]]">
            <x-slot:actions><a href="{{ route('dashboard.accounting.index') }}" class="btn btn-sm btn-outline-secondary">Comptabilité</a></x-slot:actions>
        </x-admin.chart>

        <x-admin.chart title="Nouveaux clients" icon="people" type="lines" unit="count" :labels="$short" :full="$long" :summary="'Prospects ajoutés, demandes de devis et projets lancés par mois, '.$period.'.'"
            :series="[['name' => 'Prospects ajoutés', 'values' => $newLeads, 'color' => 1], ['name' => 'Demandes de devis', 'values' => $newQuoteRequests, 'color' => 2], ['name' => 'Projets lancés', 'values' => $newProjects, 'color' => 3]]" />

        <section class="card">
            <div class="card-header">
                <h5><i class="bi bi-funnel" aria-hidden="true"></i>Prospects par étape</h5>
                <a href="{{ route('dashboard.leads.board') }}" class="btn btn-sm btn-outline-secondary">Tableau</a>
            </div>
            <div class="card-body">
                @php $most = max(1, $pipeline->max('count')); @endphp
                <ul class="hbars">
                    @foreach($pipeline as $stage)
                        <li>
                            <span>{{ $stage['label'] }}</span>
                            <b>{{ $stage['count'] }}</b>
                            <span class="hbar" aria-hidden="true"><i style="width: {{ $stage['count'] ? max(1, round($stage['count'] / $most * 100)) : 0 }}%"></i></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        <x-admin.chart title="Tâches terminées par semaine" icon="check2-square" unit="count" :labels="$weeks->map(fn ($w) => $w->format('d/m'))->all()" :full="$weeks->map(fn ($w) => 'Semaine du '.$w->isoFormat('D MMMM'))->all()" :summary="'Tâches terminées chaque semaine, sur les 12 dernières semaines.'"
            :series="[['name' => 'Tâches terminées', 'values' => $doneByWeek, 'color' => 1]]">
            <x-slot:actions><a href="{{ route('dashboard.tasks.index') }}" class="btn btn-sm btn-outline-secondary">Tâches</a></x-slot:actions>
        </x-admin.chart>
    </div>
@endsection
