{{-- Quick add. Either a fixed subject ("project:4", or "" for none) or a select of open leads, projects and quotes. --}}
@props(['subjects' => [], 'subject' => null, 'sprint' => null, 'due' => null, 'uid' => 'new-task', 'placeholder' => 'Ajouter une tâche, par exemple « Envoyer la maquette »'])
<form action="{{ route('dashboard.tasks.store') }}" method="POST" class="task-add" @if($uid === 'new-task') id="ajouter-tache" @endif>
    @csrf
    <label class="visually-hidden" for="{{ $uid }}">Nouvelle tâche</label>
    <input class="form-control task-add-title" id="{{ $uid }}" name="title" placeholder="{{ $placeholder }}" required maxlength="255">
    <label class="visually-hidden" for="{{ $uid }}-due">Pour le</label>
    <input class="form-control" type="date" id="{{ $uid }}-due" name="due_on" value="{{ $due }}" title="Pour le">
    @if($sprint)<input type="hidden" name="sprint_id" value="{{ $sprint }}">@endif
    @if($subject !== null)
        <input type="hidden" name="subject" value="{{ $subject }}">
    @elseif($subjects)
        <label class="visually-hidden" for="{{ $uid }}-subject">Projet</label>
        <select class="form-select" id="{{ $uid }}-subject" name="subject">
            <option value="">Sans projet</option>
            @foreach($subjects as $group => $items)
                @if($items)
                    <optgroup label="{{ $group }}">
                        @foreach($items as $value => $name)<option value="{{ $value }}">{{ $name }}</option>@endforeach
                    </optgroup>
                @endif
            @endforeach
        </select>
    @endif
    <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter</button>
</form>
