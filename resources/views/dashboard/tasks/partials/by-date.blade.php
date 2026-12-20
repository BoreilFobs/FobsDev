{{-- Open tasks in four sections (late, today, soon, no date), then the done ones folded. --}}
@php
    $sections = ['late' => ['En retard', 'exclamation-circle'], 'today' => ['Aujourd’hui', 'sun'], 'soon' => ['À venir', 'calendar-week'], 'someday' => ['Sans date', 'inbox']];
    $showSubject ??= true;
@endphp
<div class="d-grid gap-3">
    @foreach($sections as $key => [$label, $icon])
        @if($groups[$key]->isNotEmpty())
            <section class="card" @if($key === 'someday') id="sans-date" @endif>
                <div class="card-header"><h5 @class(['text-danger' => $key === 'late'])><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $label }} <span class="text-muted fw-normal">({{ $groups[$key]->count() }})</span></h5></div>
                <ul class="tasks">
                    @foreach($groups[$key] as $task)<x-admin.task :task="$task" :show-subject="$showSubject" />@endforeach
                </ul>
            </section>
        @endif
    @endforeach

    @if($done->isNotEmpty())
        <details class="card done-tasks">
            <summary class="card-header"><h5><i class="bi bi-check2-all" aria-hidden="true"></i>{{ $doneTitle ?? 'Terminées récemment' }}</h5></summary>
            <ul class="tasks">
                @foreach($done as $task)<x-admin.task :task="$task" :show-subject="$showSubject" />@endforeach
            </ul>
        </details>
    @endif
</div>
