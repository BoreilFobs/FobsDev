{{-- Tasks as a board, one column per status; arrows move a card to the status before or after. --}}
@php
    $statuses = App\Models\Task::STATUSES;
    $keys = array_keys($statuses);
    $columns = $open->concat($done)->groupBy('status');
@endphp
<div class="board board--tasks" tabindex="0" aria-label="Tableau des tâches par statut">
    @foreach($statuses as $status => [$label])
        @php $column = $columns[$status] ?? collect(); $i = array_search($status, $keys); @endphp
        <section @class(['board-col', 'is-empty' => $column->isEmpty()]) aria-labelledby="col-{{ $status }}">
            <h3 id="col-{{ $status }}">{{ $label }} <span class="board-count">{{ $column->count() }}</span></h3>
            <ul>
                @forelse($column as $task)
                    <li @class(['board-card', 'is-done' => $task->done_at])>
                        <a href="{{ route('dashboard.tasks.show', $task) }}" class="board-name"><i class="bi bi-{{ $task->type_icon }} board-type" title="{{ $task->type_label }}" aria-hidden="true"></i>{{ $task->title }}</a>
                        <span class="board-meta">
                            @if(in_array($task->priority, ['haute', 'urgente']))<span class="badge bg-{{ $task->priority_color }}">{{ $task->priority_label }}</span>@endif
                            @if($task->due_on && ! $task->done_at)<span @class(['task-due', 'is-late' => $task->is_overdue])><i class="bi bi-calendar3" aria-hidden="true"></i>{{ day_label($task->due_on) }}</span>@endif
                            @if($task->estimate_label)<span title="Estimation"><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ $task->estimate_label }}</span>@endif
                            @if($task->checklist_progress)<span title="Sous-tâches faites"><i class="bi bi-list-check" aria-hidden="true"></i> {{ $task->checklist_progress }}</span>@endif
                        </span>
                        <span class="board-move">
                            @foreach([[$i - 1, 'arrow-left'], [$i + 1, 'arrow-right']] as [$to, $arrow])
                                @if(isset($keys[$to]))
                                    <form action="{{ route('dashboard.tasks.update', $task) }}" method="POST">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="status" value="{{ $keys[$to] }}">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Passer à « {{ $statuses[$keys[$to]][0] }} »" aria-label="{{ $task->title }} : passer à « {{ $statuses[$keys[$to]][0] }} »"><i class="bi bi-{{ $arrow }}" aria-hidden="true"></i></button>
                                    </form>
                                @endif
                            @endforeach
                        </span>
                    </li>
                @empty
                    <li class="board-empty">Rien ici</li>
                @endforelse
            </ul>
        </section>
    @endforeach
</div>
