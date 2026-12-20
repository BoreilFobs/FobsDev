@extends('dashboard.layout')

@section('title', 'Tâches')
@section('page-title', 'Tâches')

@section('content')
    <x-admin.page-head title="Tâches" :subtitle="$view === 'projets' ? 'Choisissez un projet pour voir et gérer ses tâches.' : ($openCount ? $openCount.' '.($openCount > 1 ? 'tâches ouvertes' : 'tâche ouverte').', tous projets confondus.' : 'Tout est fait.')">
        <x-slot:actions>
            <nav class="segmented" aria-label="Classer les tâches">
                <a href="{{ route('dashboard.tasks.index') }}" class="btn" @if($view === 'projets') aria-current="page" @endif><i class="bi bi-kanban" aria-hidden="true"></i>Par projet</a>
                <a href="{{ route('dashboard.tasks.index', ['vue' => 'date']) }}" class="btn" @if($view === 'date') aria-current="page" @endif><i class="bi bi-calendar3" aria-hidden="true"></i>Par date</a>
            </nav>
            <a href="{{ route('dashboard.projects.create') }}" class="btn btn-outline-secondary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nouveau projet</a>
            <a href="{{ route('dashboard.tasks.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nouvelle tâche</a>
        </x-slot:actions>
    </x-admin.page-head>

    <section class="card mb-3">
        <div class="card-body">
            <x-admin.task-add :subjects="$subjects" />
        </div>
    </section>

    @if($view === 'projets')
        <section class="card" aria-label="Projets">
            <ul class="project-list">
                @foreach($projects as $g)
                    @php $pct = $g['total'] ? round($g['doneCount'] / $g['total'] * 100) : 0; @endphp
                    <li>
                        <a class="project-row" href="{{ $g['tasksUrl'] }}">
                            <i class="bi bi-{{ $g['icon'] }} project-row-icon" aria-hidden="true"></i>
                            <span class="project-row-main">
                                <b>{{ $g['title'] }}</b>
                                <span class="project-row-meta">
                                    @if($g['kind'])<span>{{ $g['kind'] }}</span>@endif
                                    @if($g['due'])<span @class(['is-late' => $g['due']->lt(today())])>Livraison {{ mb_strtolower(day_label($g['due'])) }}</span>@endif
                                    @if($g['next'])<span>Prochaine tâche {{ mb_strtolower(day_label($g['next'])) }}</span>@endif
                                </span>
                            </span>
                            <span class="project-row-counts">
                                <span><b>{{ $g['open']->count() }}</b> à faire</span>
                                @if($g['late'])<span class="is-late"><b>{{ $g['late'] }}</b> en retard</span>@endif
                            </span>
                            <span class="project-progress">
                                <span class="paid-bar" role="img" aria-label="{{ $pct }} % fait"><i style="width: {{ $pct }}%"></i></span>
                                <span>{{ $g['doneCount'] }}/{{ $g['total'] }}</span>
                            </span>
                            <i class="bi bi-chevron-right project-row-go" aria-hidden="true"></i>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @else
        @if(! $openCount)
            <section class="card mb-3"><x-admin.empty icon="check2-all" text="Aucune tâche ouverte. Ajoutez-en une au-dessus." /></section>
        @endif
        @include('dashboard.tasks.partials.by-date')
    @endif
@endsection
