{{-- One task line: tick, title, when, what it is about; edit and delete behind the "…" button. --}}
@props(['task', 'showSubject' => true])
@php
    $s = $task->subject;
    $sUrl = match (true) {
        $s instanceof App\Models\Lead => route('dashboard.leads.show', $s),
        $s instanceof App\Models\Project => route('dashboard.projects.show', $s),
        $s instanceof App\Models\Quote => route('dashboard.quotes.show', $s),
        default => null,
    };
@endphp
<li @class(['task', 'is-done' => $task->done_at, 'is-late' => $task->is_overdue])>
    <form action="{{ route('dashboard.tasks.toggle', $task) }}" method="POST">
        @csrf @method('PATCH')
        <button type="submit" class="task-check" aria-label="{{ $task->done_at ? 'Rouvrir' : 'Marquer comme faite' }} : {{ $task->title }}"><i class="bi bi-check-lg" aria-hidden="true"></i></button>
    </form>
    <div class="task-main">
        <a class="task-title" href="{{ route('dashboard.tasks.show', $task) }}">@if($task->type !== 'tache')<i class="bi bi-{{ $task->type_icon }} task-type" title="{{ $task->type_label }}" aria-label="{{ $task->type_label }} :"></i>@endif{{ $task->title }}</a>
        <span class="task-meta">
            @if(! in_array($task->status, ['a_faire', 'fait']))<span class="badge bg-{{ $task->status_color }}">{{ $task->status_label }}</span>@endif
            @if(in_array($task->priority, ['haute', 'urgente']))<span class="badge bg-{{ $task->priority_color }}">{{ $task->priority_label }}</span>@endif
            @if($task->done_at)
                <span>Faite le {{ $task->done_at->format('d/m') }}</span>
            @elseif($task->due_on)
                <span class="task-due"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ day_label($task->due_on) }}</span>
            @endif
            @if($showSubject && $sUrl)
                <a href="{{ $sUrl }}"><i class="bi bi-link-45deg" aria-hidden="true"></i>{{ $s->company_name ?? $s->title ?? $s->full_name }}</a>
            @endif
            @if($task->estimate_label)<span title="Estimation"><i class="bi bi-hourglass-split" aria-hidden="true"></i>{{ $task->estimate_label }}</span>@endif
            @if($task->checklist_progress)<span title="Sous-tâches faites"><i class="bi bi-list-check" aria-hidden="true"></i>{{ $task->checklist_progress }}</span>@endif
            @if($task->source === 'ia')<span class="badge bg-info">Ajoutée par l’IA</span>@endif
        </span>
        @if($task->notes)<span class="task-notes">{{ Str::limit($task->notes, 180) }}</span>@endif
    </div>
    <details class="task-more">
        <summary class="btn btn-sm btn-outline-secondary" aria-label="Modifier ou supprimer : {{ $task->title }}"><i class="bi bi-three-dots" aria-hidden="true"></i></summary>
        <div class="task-edit">
            <form action="{{ route('dashboard.tasks.update', $task) }}" method="POST" class="d-grid gap-2">
                @csrf @method('PUT')
                <label class="form-label mb-0" for="t-title-{{ $task->id }}">Tâche</label>
                <input class="form-control" id="t-title-{{ $task->id }}" name="title" value="{{ $task->title }}" required maxlength="255">
                <label class="form-label mb-0" for="t-due-{{ $task->id }}">Pour le</label>
                <input class="form-control" type="date" id="t-due-{{ $task->id }}" name="due_on" value="{{ $task->due_on?->toDateString() }}">
                @php
                    $current = $s ? $s->getMorphClass().':'.$s->getKey() : '';
                    $choices = once(fn () => App\Http\Controllers\TaskController::subjects());
                @endphp
                <label class="form-label mb-0" for="t-subject-{{ $task->id }}">Projet</label>
                <select class="form-select" id="t-subject-{{ $task->id }}" name="subject">
                    <option value="">Sans projet</option>
                    @if($current && ! collect($choices)->contains(fn ($items) => isset($items[$current])))
                        <option value="{{ $current }}" selected>{{ $s->title ?? $s->company_name ?? $s->full_name }}</option>
                    @endif
                    @foreach($choices as $group => $items)
                        @if($items)
                            <optgroup label="{{ $group }}">
                                @foreach($items as $value => $name)<option value="{{ $value }}" @selected($value === $current)>{{ $name }}</option>@endforeach
                            </optgroup>
                        @endif
                    @endforeach
                </select>
                <label class="form-label mb-0" for="t-notes-{{ $task->id }}">Détails</label>
                <textarea class="form-control" id="t-notes-{{ $task->id }}" name="notes" rows="2">{{ $task->notes }}</textarea>
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
            </form>
            <form action="{{ route('dashboard.tasks.destroy', $task) }}" method="POST" data-confirm="Supprimer la tâche « {{ $task->title }} » ?">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer</button>
            </form>
        </div>
    </details>
</li>
