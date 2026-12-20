{{-- Journal of a lead, quote or project: note an exchange, set the next follow-up, read the history. --}}
@props(['subject', 'type'])
<section class="card" id="journal">
    <div class="card-header"><h5><i class="bi bi-journal-text" aria-hidden="true"></i>Journal des échanges</h5></div>
    <div class="card-body">
        <form action="{{ route('dashboard.activities.store', [$type, $subject->id]) }}" method="POST" class="journal-form">
            @csrf
            <fieldset class="journal-types">
                <legend class="form-label">Type d’échange</legend>
                @foreach(App\Models\Activity::TYPES as $value => [$label, $icon])
                    <input type="radio" class="btn-check" name="type" id="j-{{ $value }}" value="{{ $value }}" @checked(old('type', 'appel') === $value)>
                    <label class="btn btn-sm btn-outline-secondary" for="j-{{ $value }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $label }}</label>
                @endforeach
            </fieldset>
            <div>
                <label class="form-label" for="j-body">Ce qui a été dit ou décidé</label>
                <textarea class="form-control" id="j-body" name="body" rows="2" maxlength="5000" placeholder="Par exemple : intéressé, rappeler après le 5 pour le budget">{{ old('body') }}</textarea>
            </div>
            <div class="journal-dates">
                <div>
                    <label class="form-label" for="j-day">Date</label>
                    <input class="form-control" type="date" id="j-day" name="happened_on" value="{{ old('happened_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                </div>
                <div>
                    <label class="form-label" for="j-next">Prochaine relance <span class="text-muted fw-normal">(facultatif)</span></label>
                    <input class="form-control" type="date" id="j-next" name="follow_up_on" value="{{ old('follow_up_on') }}" min="{{ today()->toDateString() }}">
                </div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>Noter</button>
            </div>
        </form>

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
            <p class="text-muted mb-0 mt-3">Rien de noté pour l’instant. Chaque appel, message ou rendez-vous noté ici reste dans l’historique.</p>
        @endif
    </div>
</section>
