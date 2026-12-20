{{-- The full task form, for a new task and on a task's page. $task, $subjects (grouped select), $sprints (by project). --}}
@php
    $field = fn ($name, $base = 'form-control') => $errors->has($name) ? "$base is-invalid" : $base;
    $v = fn ($name) => old($name, $task->{$name} instanceof Carbon\CarbonInterface ? $task->{$name}->toDateString() : $task->{$name});
    $subjectValue = old('subject', $task->subject_type ? $task->subject_type.':'.$task->subject_id : '');
    $subjectName = $task->subject?->title ?? $task->subject?->company_name ?? $task->subject?->full_name;
@endphp
<div class="card-body row g-3">
    <div class="col-12">
        <label for="title" class="form-label">Titre<span class="req">*</span></label>
        <input class="{{ $field('title') }}" id="title" name="title" value="{{ $v('title') }}" required maxlength="255" placeholder="Page de paiement Mobile Money" @unless($task->exists) autofocus @endunless>
        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-12">
        <label for="notes" class="form-label">Description</label>
        <textarea class="{{ $field('notes') }}" id="notes" name="notes" rows="7" maxlength="20000" placeholder="Ce qu’il faut faire, pourquoi, et comment savoir que c’est fini.">{{ $v('notes') }}</textarea>
        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-6 col-lg-4">
        <label for="status" class="form-label">Statut</label>
        <select class="form-select" id="status" name="status">
            @foreach(App\Models\Task::STATUSES as $value => [$label])<option value="{{ $value }}" @selected($v('status') === $value)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div class="col-6 col-lg-4">
        <label for="priority" class="form-label">Priorité</label>
        <select class="form-select" id="priority" name="priority">
            @foreach(App\Models\Task::PRIORITIES as $value => [$label])<option value="{{ $value }}" @selected($v('priority') === $value)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div class="col-6 col-lg-4">
        <label for="type" class="form-label">Type</label>
        <select class="form-select" id="type" name="type">
            @foreach(App\Models\Task::TYPES as $value => [$label])<option value="{{ $value }}" @selected($v('type') === $value)>{{ $label }}</option>@endforeach
        </select>
    </div>

    <div class="col-6 col-lg-4">
        <label for="due_on" class="form-label">Échéance</label>
        <input class="{{ $field('due_on') }}" type="date" id="due_on" name="due_on" value="{{ $v('due_on') }}">
        @error('due_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-6 col-lg-4">
        <label for="estimate" class="form-label">Heures estimées</label>
        <input class="{{ $field('estimate') }}" type="number" id="estimate" name="estimate" value="{{ $v('estimate') !== null ? (float) $v('estimate') : '' }}" min="0" max="999" step="0.25" inputmode="decimal" placeholder="2">
        @error('estimate')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="subject" class="form-label">Projet</label>
        <select class="{{ $field('subject', 'form-select') }}" id="subject" name="subject">
            <option value="">Sans projet</option>
            @if($subjectValue && ! collect($subjects)->contains(fn ($items) => isset($items[$subjectValue])))
                <option value="{{ $subjectValue }}" selected>{{ $subjectName }}</option>
            @endif
            @foreach($subjects as $group => $items)
                @if($items)
                    <optgroup label="{{ $group }}">
                        @foreach($items as $value => $name)<option value="{{ $value }}" @selected($value === $subjectValue)>{{ $name }}</option>@endforeach
                    </optgroup>
                @endif
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label for="sprint_id" class="form-label">Sprint</label>
        <select class="{{ $field('sprint_id', 'form-select') }}" id="sprint_id" name="sprint_id" aria-describedby="sprint-help">
            <option value="">Backlog, aucun sprint</option>
            @foreach($sprints as $projectTitle => $items)
                <optgroup label="{{ $projectTitle }}">
                    @foreach($items as $id => $name)<option value="{{ $id }}" @selected((string) $id === (string) $v('sprint_id'))>{{ $name }}</option>@endforeach
                </optgroup>
            @endforeach
        </select>
        <span class="form-text" id="sprint-help">Choisir un sprint range la tâche dans le projet de ce sprint.</span>
    </div>
</div>
