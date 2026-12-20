@extends('dashboard.layout')

@section('title', 'Prospects, tableau')
@section('page-title', 'Prospects')

@php $keys = array_keys($statuses); @endphp

@section('content')
    <x-admin.page-head title="Prospects" subtitle="Une colonne par étape. Les flèches font passer un prospect à l’étape d’avant ou d’après.">
        <x-slot:actions>
            @include('dashboard.leads.partials.view-switch', ['board' => true])
            <a href="{{ route('dashboard.leads.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Nouveau prospect</a>
        </x-slot:actions>
    </x-admin.page-head>

    <div class="board" tabindex="0" aria-label="Tableau des prospects par étape">
        @foreach($statuses as $status => $label)
            @php $column = $leads[$status] ?? collect(); $i = array_search($status, $keys); @endphp
            <section @class(['board-col', 'is-empty' => $column->isEmpty()]) aria-labelledby="col-{{ $status }}">
                <h3 id="col-{{ $status }}">{{ $label }} <span class="board-count">{{ $column->count() }}</span></h3>
                <ul>
                    @forelse($column as $lead)
                        <li class="board-card">
                            <a href="{{ route('dashboard.leads.show', $lead) }}" class="board-name">{{ $lead->company_name }}</a>
                            <span class="board-meta">
                                <span class="badge bg-{{ $lead->priority_color }}">{{ $lead->priority_label }}</span>
                                @if($lead->next_follow_up_date)
                                    <span @class(['task-due', 'is-late' => $lead->is_overdue])><i class="bi bi-calendar3" aria-hidden="true"></i>{{ day_label($lead->next_follow_up_date) }}</span>
                                @endif
                            </span>
                            @if($lead->contact_person)<span class="cell-sub">{{ $lead->contact_person }}</span>@endif
                            <span class="board-move">
                                @foreach([[$i - 1, 'arrow-left', 'Étape précédente'], [$i + 1, 'arrow-right', 'Étape suivante']] as [$to, $arrow, $hint])
                                    @if(isset($keys[$to]))
                                        <form action="{{ route('dashboard.leads.updateStatus', $lead) }}" method="POST">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="{{ $keys[$to] }}">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" title="{{ $hint }} : {{ $statuses[$keys[$to]] }}" aria-label="{{ $lead->company_name }} : passer à « {{ $statuses[$keys[$to]] }} »"><i class="bi bi-{{ $arrow }}" aria-hidden="true"></i></button>
                                        </form>
                                    @endif
                                @endforeach
                            </span>
                        </li>
                    @empty
                        <li class="board-empty">Aucun prospect</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>
@endsection
