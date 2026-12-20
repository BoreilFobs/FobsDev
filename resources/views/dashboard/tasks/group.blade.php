@extends('dashboard.layout')

@section('title', $g['title'].' · Tâches')
@section('page-title', 'Tâches')

@php
    $pct = $g['total'] ? round($g['doneCount'] / $g['total'] * 100) : 0;
    $subtitle = collect([$g['kind'], $g['openCount'] ? $g['openCount'].' à faire' : 'Rien à faire', $g['due'] ? 'livraison '.mb_strtolower(day_label($g['due'])) : null])->filter()->implode(', ').'.';
    $here = fn (array $q = []) => $g['tasksUrl'].'?'.http_build_query(array_merge(['sprint' => $pick, 'vue' => $view], $q));
    $openSprints = $sprints->whereNull('closed_at');
    $closedSprints = $sprints->whereNotNull('closed_at');
    $newTaskUrl = route('dashboard.tasks.create', array_filter(['sujet' => $g['key'] ?: null, 'sprint' => $sprint?->id]));
@endphp

@section('content')
    <x-admin.page-head :title="$g['title']" :subtitle="$subtitle" :back="route('dashboard.tasks.index')">
        <x-slot:actions>
            @if($g['url'])
                <a href="{{ $g['url'] }}" class="btn btn-outline-secondary"><i class="bi bi-{{ $g['icon'] }}" aria-hidden="true"></i>{{ $project ? 'Le projet' : ($g['subject'] instanceof App\Models\Lead ? 'Le prospect' : 'Le devis') }}</a>
            @endif
            <a href="{{ $newTaskUrl }}" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nouvelle tâche</a>
        </x-slot:actions>
    </x-admin.page-head>

    @php
        $viewSwitch = '<nav class="segmented view-pick" aria-label="Affichage des tâches">'
            .'<a href="'.e($here(['vue' => 'tableau'])).'" class="btn"'.($view === 'tableau' ? ' aria-current="page"' : '').'><i class="bi bi-kanban" aria-hidden="true"></i>Tableau</a>'
            .'<a href="'.e($here(['vue' => 'liste'])).'" class="btn"'.($view === 'liste' ? ' aria-current="page"' : '').'><i class="bi bi-list-ul" aria-hidden="true"></i>Liste</a></nav>';
    @endphp
    @if($project)
        <div class="sprint-bar">
            <nav class="segmented" aria-label="Sprints">
                @foreach($openSprints as $s)
                    <a href="{{ $here(['sprint' => $s->id]) }}" class="btn" @if($pick === (string) $s->id) aria-current="page" @endif>{{ $s->name }} <span class="seg-count">{{ $s->open_count }}</span></a>
                @endforeach
                <a href="{{ $here(['sprint' => 'backlog']) }}" class="btn" @if($pick === 'backlog') aria-current="page" @endif>Backlog <span class="seg-count">{{ $backlogCount }}</span></a>
                <a href="{{ $here(['sprint' => 'tous']) }}" class="btn" @if($pick === 'tous') aria-current="page" @endif>Tout</a>
            </nav>
            @if($closedSprints->isNotEmpty())
                <details class="task-more">
                    <summary class="btn btn-outline-secondary">Sprints terminés ({{ $closedSprints->count() }})</summary>
                    <div class="task-edit">
                        @foreach($closedSprints->sortByDesc('starts_on') as $s)
                            <a href="{{ $here(['sprint' => $s->id]) }}">{{ $s->name }}, clos le {{ $s->closed_at->format('d/m/Y') }}</a>
                        @endforeach
                    </div>
                </details>
            @endif
            <details class="task-more">
                <summary class="btn btn-outline-secondary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nouveau sprint</summary>
                <form action="{{ route('dashboard.sprints.store', $project) }}" method="POST" class="task-edit">
                    @csrf
                    @include('dashboard.tasks.partials.sprint-fields', ['s' => new App\Models\Sprint(['name' => App\Models\Sprint::nextName($project), 'starts_on' => today(), 'ends_on' => today()->addDays(13)]), 'uid' => 'new'])
                    <button type="submit" class="btn btn-primary btn-sm">Créer le sprint</button>
                </form>
            </details>
            {!! $viewSwitch !!}
        </div>
    @else
        <div class="sprint-bar">{!! $viewSwitch !!}</div>
    @endif

    @if($sprint)
        @php $sp = ($sprint->tasks_count) ? round($sprintDone / $sprint->tasks_count * 100) : 0; @endphp
        <section class="card sprint-card mb-3">
            <div class="card-body">
                <div class="sprint-head">
                    <div>
                        <h3 class="h5 m-0">{{ $sprint->name }} <span class="badge bg-{{ $sprint->state === 'en_cours' ? 'primary' : ($sprint->state === 'termine' ? 'success' : 'secondary') }}">{{ $sprint->state_label }}</span></h3>
                        <p class="text-muted m-0">Du {{ $sprint->starts_on->translatedFormat('j F') }} au {{ $sprint->ends_on->translatedFormat('j F Y') }}@if(! $sprint->closed_at && $sprint->ends_on->isPast()), <span class="text-danger">fin dépassée</span>@elseif(! $sprint->closed_at && $sprint->state === 'en_cours'), {{ today()->diffInDays($sprint->ends_on) + 1 }} jours restants @endif</p>
                    </div>
                    <div class="project-progress">
                        <span class="paid-bar" role="img" aria-label="{{ $sp }} % fait"><i style="width: {{ $sp }}%"></i></span>
                        <span>{{ $sprintDone }}/{{ $sprint->tasks_count }} faites</span>
                        @if($sprintHours[1] > 0)<span>{{ rtrim(rtrim(number_format($sprintHours[0], 1, ',', ''), '0'), ',') }} h sur {{ rtrim(rtrim(number_format($sprintHours[1], 1, ',', ''), '0'), ',') }} h</span>@endif
                    </div>
                </div>
                @if($sprint->goal)<p class="sprint-goal"><b>Objectif :</b> {{ $sprint->goal }}</p>@endif
                <div class="steps-actions">
                    <details class="task-more">
                        <summary class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil" aria-hidden="true"></i>Modifier</summary>
                        <form action="{{ route('dashboard.sprints.update', $sprint) }}" method="POST" class="task-edit task-edit--left">
                            @csrf @method('PUT')
                            @include('dashboard.tasks.partials.sprint-fields', ['s' => $sprint, 'uid' => 'edit'])
                            <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                        </form>
                    </details>
                    @unless($sprint->closed_at)
                        <details class="task-more">
                            <summary class="btn btn-sm btn-outline-secondary"><i class="bi bi-flag" aria-hidden="true"></i>Clore le sprint</summary>
                            <form action="{{ route('dashboard.sprints.close', $sprint) }}" method="POST" class="task-edit task-edit--left">
                                @csrf @method('PATCH')
                                <label class="form-label mb-0" for="move_to">Les tâches non terminées vont dans</label>
                                <select class="form-select" id="move_to" name="move_to">
                                    <option value="">Le backlog</option>
                                    @foreach($openSprints->where('id', '!=', $sprint->id) as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Clore {{ $sprint->name }}</button>
                            </form>
                        </details>
                    @endunless
                    <form action="{{ route('dashboard.sprints.destroy', $sprint) }}" method="POST" data-confirm="Supprimer {{ $sprint->name }} ? Ses tâches restent, dans le backlog.">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer</button>
                    </form>
                </div>
            </div>
        </section>
    @elseif($project && $sprints->isEmpty())
        <p class="form-text mb-3">Pas encore de sprint. Un sprint regroupe le travail d’une ou deux semaines autour d’un objectif ; les tâches hors sprint restent dans le backlog.</p>
    @endif

    <section class="card mb-3">
        <div class="card-body">
            <x-admin.task-add :subject="$g['key']" :uid="'quick'" :placeholder="'Ajout rapide'.($sprint ? ' dans '.$sprint->name : '').', par exemple « Corriger le menu sur téléphone »'" :sprint="$sprint?->id" />
        </div>
    </section>

    @if($open->isEmpty() && $done->isEmpty())
        <section class="card"><x-admin.empty icon="check2-square" :text="$sprint ? 'Aucune tâche dans '.$sprint->name.'. Ajoutez-en une, ou choisissez ce sprint sur la page d’une tâche du backlog.' : 'Aucune tâche ici pour l’instant.'" /></section>
    @elseif($view === 'tableau')
        @include('dashboard.tasks.partials.board')
    @else
        @include('dashboard.tasks.partials.by-date', ['showSubject' => false, 'doneTitle' => 'Terminées ('.$done->count().($done->count() >= 50 ? ', les plus récentes' : '').')'])
    @endif
@endsection
