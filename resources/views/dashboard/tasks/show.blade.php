@extends('dashboard.layout')

@php
    $back = App\Http\Controllers\TaskController::groupUrl($task->subject);
    $place = collect([$task->subject?->title ?? $task->subject?->company_name ?? $task->subject?->full_name, $task->sprint?->name])->filter()->implode(', ');
    $items = $task->checklist ?? [];
@endphp

@section('title', $task->title)
@section('page-title', 'Tâches')

@section('content')
    <x-admin.page-head :title="$task->title" :subtitle="$place ?: 'Sans projet'" :back="$back">
        <x-slot:actions>
            <form action="{{ route('dashboard.tasks.toggle', $task) }}" method="POST">
                @csrf @method('PATCH')
                @if($task->done_at)
                    <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Rouvrir</button>
                @else
                    <button type="submit" class="btn btn-outline-success"><i class="bi bi-check-lg" aria-hidden="true"></i>Marquer comme faite</button>
                @endif
            </form>
        </x-slot:actions>
    </x-admin.page-head>
    <p class="chips mb-3">
        <span class="badge bg-{{ $task->status_color }}">{{ $task->status_label }}</span>
        @if(in_array($task->priority, ['haute', 'urgente']))<span class="badge bg-{{ $task->priority_color }}">Priorité {{ mb_strtolower($task->priority_label) }}</span>@endif
        <span class="badge bg-secondary"><i class="bi bi-{{ $task->type_icon }}" aria-hidden="true"></i> {{ $task->type_label }}</span>
        @if($task->is_overdue)<span class="badge bg-danger">En retard</span>@endif
    </p>

    <div class="row g-3">
        <div class="col-12 col-xl-8">
            <form action="{{ route('dashboard.tasks.update', $task) }}" method="POST" class="card">
                @csrf @method('PUT')
                @include('dashboard.tasks.partials.form')
                <div class="card-foot d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>Enregistrer</button>
                </div>
            </form>
        </div>

        <div class="col-12 col-xl-4 d-grid gap-3 align-content-start">
            <section class="card" aria-labelledby="checklist-title">
                <div class="card-header">
                    <h5 id="checklist-title"><i class="bi bi-list-check" aria-hidden="true"></i>Sous-tâches</h5>
                    @if($task->checklist_progress)<span class="text-muted small">{{ $task->checklist_progress }}</span>@endif
                </div>
                <form action="{{ route('dashboard.tasks.checklist', $task) }}" method="POST" data-autosubmit>
                    @csrf @method('PUT')
                    @if($items)
                        <ul class="checklist">
                            @foreach($items as $i => $item)
                                <li>
                                    <input type="hidden" name="items[{{ $i }}][done]" value="0">
                                    <input class="form-check-input" type="checkbox" name="items[{{ $i }}][done]" value="1" id="item-{{ $i }}" @checked($item['done'] ?? false) aria-label="Fait : {{ $item['text'] }}">
                                    <label class="visually-hidden" for="item-text-{{ $i }}">Sous-tâche {{ $i + 1 }}</label>
                                    <input class="form-control form-control-sm" id="item-text-{{ $i }}" name="items[{{ $i }}][text]" value="{{ $item['text'] }}" maxlength="255">
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="card-body d-grid gap-2">
                        <label for="new_items" class="form-label mb-0">Ajouter, une par ligne</label>
                        <textarea class="form-control" id="new_items" name="new_items" rows="2" placeholder="Tester sur un vrai téléphone"></textarea>
                        <span class="form-text mt-0">Cocher enregistre tout de suite. Videz un texte pour retirer la sous-tâche.</span>
                        <button type="submit" class="btn btn-outline-secondary btn-sm justify-self-end">Enregistrer les sous-tâches</button>
                    </div>
                </form>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-info-circle" aria-hidden="true"></i>Suivi</h5></div>
                <div class="card-body">
                    <dl class="details">
                        <dt>Créée</dt><dd>{{ $task->created_at->format('d/m/Y') }}@if($task->source === 'ia'), par l’IA @endif</dd>
                        <dt>Modifiée</dt><dd>{{ $task->updated_at->diffForHumans() }}</dd>
                        @if($task->done_at)<dt>Terminée</dt><dd>{{ $task->done_at->format('d/m/Y') }}</dd>@endif
                        @if($task->estimate_label)<dt>Estimation</dt><dd>{{ $task->estimate_label }}</dd>@endif
                        @if($task->sprint)<dt>Sprint</dt><dd><a href="{{ $back }}?sprint={{ $task->sprint_id }}">{{ $task->sprint->name }}</a>, du {{ $task->sprint->starts_on->format('d/m') }} au {{ $task->sprint->ends_on->format('d/m') }}</dd>@endif
                    </dl>
                </div>
            </section>

            <form action="{{ route('dashboard.tasks.destroy', $task) }}" method="POST" data-confirm="Supprimer la tâche « {{ $task->title }} » ?">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer la tâche</button>
            </form>
        </div>
    </div>
@endsection
