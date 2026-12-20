{{-- Name, dates and goal of a sprint ($s), for the new-sprint and edit forms. --}}
<label class="form-label mb-0" for="sprint-name-{{ $uid }}">Nom</label>
<input class="form-control" id="sprint-name-{{ $uid }}" name="name" value="{{ $s->name }}" required maxlength="120">
<div class="d-flex gap-2">
    <div class="flex-fill"><label class="form-label mb-0" for="sprint-start-{{ $uid }}">Début</label><input class="form-control" type="date" id="sprint-start-{{ $uid }}" name="starts_on" value="{{ $s->starts_on?->toDateString() }}" required></div>
    <div class="flex-fill"><label class="form-label mb-0" for="sprint-end-{{ $uid }}">Fin</label><input class="form-control" type="date" id="sprint-end-{{ $uid }}" name="ends_on" value="{{ $s->ends_on?->toDateString() }}" required></div>
</div>
<label class="form-label mb-0" for="sprint-goal-{{ $uid }}">Objectif</label>
<textarea class="form-control" id="sprint-goal-{{ $uid }}" name="goal" rows="2" maxlength="2000" placeholder="Le client peut payer en ligne">{{ $s->goal }}</textarea>
