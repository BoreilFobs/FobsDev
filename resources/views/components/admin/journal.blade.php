{{-- Journal of a lead, quote or project: note an exchange, set the next follow-up, read the history. --}}
@props(['subject', 'type'])
<section class="card" id="journal">
    <div class="card-header">
        <h5><i class="bi bi-journal-text" aria-hidden="true"></i>Journal des échanges</h5>
        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#noter-echange"><i class="bi bi-plus-lg" aria-hidden="true"></i>Noter un échange</button>
    </div>
    <div class="card-body">

        @if($subject->activities->isNotEmpty())
            <ol class="journal">
                @foreach($subject->activities as $activity)
                    @php [$label, $icon] = App\Models\Activity::TYPES[$activity->type] ?? ['Note', 'sticky']; @endphp
                    <li>
                        <span class="journal-icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                        <div class="journal-main">
                            <p class="journal-head"><b>{{ $label }}</b> <time datetime="{{ $activity->happened_at->toIso8601String() }}">{{ $activity->happened_at->isToday() ? 'aujourd’hui' : 'le '.$activity->happened_at->format('d/m/Y') }}</time></p>
                            @if($activity->body)<p class="journal-body">{{ $activity->body }}</p>@endif
                        </div>
                        <form action="{{ route('dashboard.activities.destroy', $activity) }}" method="POST" data-confirm="Supprimer cette entrée du journal ?">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="Supprimer l’entrée du {{ $activity->happened_at->format('d/m/Y') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                        </form>
                    </li>
                @endforeach
            </ol>
        @else
            <p class="text-muted mb-0">Rien de noté pour l’instant. Chaque appel, message ou rendez-vous noté avec « Noter un échange » reste ici.</p>
        @endif
    </div>
</section>

<x-admin.modal id="noter-echange" title="Noter un échange" :open="$errors->hasAny(['type', 'body', 'happened_on', 'follow_up_on'])">
    <form action="{{ route('dashboard.activities.store', [$type, $subject->id]) }}" method="POST">
        @csrf
        <div class="modal-body journal-form">
            <fieldset class="journal-types">
                <legend class="form-label">Type d’échange</legend>
                @foreach(App\Models\Activity::TYPES as $value => [$label, $icon])
                    <input type="radio" class="btn-check" name="type" id="j-{{ $value }}" value="{{ $value }}" @checked(old('type', 'appel') === $value)>
                    <label class="btn btn-sm btn-outline-secondary" for="j-{{ $value }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $label }}</label>
                @endforeach
            </fieldset>
            <div>
                <label class="form-label" for="j-body">Ce qui a été dit ou décidé</label>
                <textarea class="form-control @error('body') is-invalid @enderror" id="j-body" name="body" rows="4" maxlength="5000" placeholder="Par exemple : intéressé, rappeler après le 5 pour le budget">{{ old('body') }}</textarea>
                @error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="j-day">Date</label>
                    <input class="form-control @error('happened_on') is-invalid @enderror" type="date" id="j-day" name="happened_on" value="{{ old('happened_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                    @error('happened_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="j-next">Prochaine relance <span class="text-muted fw-normal">(facultatif)</span></label>
                    <input class="form-control @error('follow_up_on') is-invalid @enderror" type="date" id="j-next" name="follow_up_on" value="{{ old('follow_up_on') }}" min="{{ today()->toDateString() }}">
                    @error('follow_up_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>Noter l’échange</button>
        </div>
    </form>
</x-admin.modal>
