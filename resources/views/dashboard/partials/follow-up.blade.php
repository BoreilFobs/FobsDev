{{-- A lead whose follow-up is due, in the agenda --}}
<li @class(['task', 'is-late' => $lead->next_follow_up_date->lt(today())])>
    <span class="task-icon" aria-hidden="true"><i class="bi bi-crosshair"></i></span>
    <div class="task-main">
        <a class="task-title" href="{{ route('dashboard.leads.show', $lead) }}">Relancer {{ $lead->company_name }}</a>
        <span class="task-meta">
            <span class="task-due"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ day_label($lead->next_follow_up_date) }}</span>
            <span>{{ $lead->status_label }}</span>
            @if($lead->contact_phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $lead->contact_phone) }}"><i class="bi bi-telephone" aria-hidden="true"></i>{{ $lead->contact_phone }}</a>@endif
        </span>
    </div>
    <a href="{{ route('dashboard.leads.show', $lead) }}#noter-echange" class="btn btn-sm btn-outline-primary">Noter l’échange</a>
</li>
