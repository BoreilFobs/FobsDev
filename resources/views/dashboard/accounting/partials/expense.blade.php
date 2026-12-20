{{-- One expense line in the month: date, label, amount, edit or delete behind "…". --}}
<li>
    <span class="ledger-date">{{ $e->spent_on->format('d/m') }}</span>
    <span class="ledger-main">
        <b>{{ $e->label }}</b>
        <span class="cell-sub">{{ $e->category_label }}{{ $e->recurring_expense_id ? ', automatique' : '' }}@if($e->project), <a href="{{ route('dashboard.projects.show', $e->project) }}">{{ $e->project->title }}</a>@endif</span>
    </span>
    <span class="is-out text-nowrap">− {{ money($e->amount) }}</span>
    <details class="task-more">
        <summary class="btn btn-sm btn-outline-secondary" aria-label="Modifier ou supprimer : {{ $e->label }} du {{ $e->spent_on->format('d/m') }}"><i class="bi bi-three-dots" aria-hidden="true"></i></summary>
        <div class="task-edit">
            <form action="{{ route('dashboard.expenses.update', $e) }}" method="POST" class="d-grid gap-2">
                @csrf @method('PUT')
                <label class="form-label mb-0" for="e-label-{{ $e->id }}">Libellé</label>
                <input class="form-control" id="e-label-{{ $e->id }}" name="label" value="{{ $e->label }}" required maxlength="255">
                <label class="form-label mb-0" for="e-amount-{{ $e->id }}">Montant</label>
                <input class="form-control" type="number" id="e-amount-{{ $e->id }}" name="amount" value="{{ $e->amount + 0 }}" min="0.01" step="any" required>
                <label class="form-label mb-0" for="e-date-{{ $e->id }}">Date</label>
                <input class="form-control" type="date" id="e-date-{{ $e->id }}" name="spent_on" value="{{ $e->spent_on->toDateString() }}" required>
                <label class="form-label mb-0" for="e-cat-{{ $e->id }}">Catégorie</label>
                <select class="form-select" id="e-cat-{{ $e->id }}" name="category">
                    @foreach($categories as $value => $text)<option value="{{ $value }}" @selected($e->category === $value)>{{ $text }}</option>@endforeach
                </select>
                <input type="hidden" name="project_id" value="{{ $e->project_id }}">
                <input type="hidden" name="note" value="{{ $e->note }}">
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
            </form>
            <form action="{{ route('dashboard.expenses.destroy', $e) }}" method="POST" data-confirm="Supprimer la dépense « {{ $e->label }} » du {{ $e->spent_on->format('d/m') }} ?">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer</button>
            </form>
        </div>
    </details>
</li>
