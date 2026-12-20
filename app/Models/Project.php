<?php

namespace App\Models;

use App\Models\Concerns\HasWork;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

/** A project: work a client signed for (price, payments, balance) or an internal one with no client. Tasks group under it. */
class Project extends Model
{
    use HasWork;

    /** status => [label, badge colour] */
    public const STATUSES = [
        'en_cours' => ['En cours', 'primary'],
        'livre' => ['Livré', 'success'],
        'annule' => ['Annulé', 'secondary'],
    ];

    protected $fillable = ['title', 'client_name', 'client_email', 'client_phone', 'lead_id', 'quote_id', 'amount', 'status', 'starts_on', 'due_on', 'notes'];

    protected $casts = ['amount' => 'decimal:2', 'starts_on' => 'date', 'due_on' => 'date'];

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('paid_on')->orderByDesc('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class)->orderBy('starts_on');
    }

    /** The sprint being worked on: started, not closed; the earliest if several. */
    public function currentSprint(): ?Sprint
    {
        return $this->sprints()->whereNull('closed_at')->whereDate('starts_on', '<=', today())->first();
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function getPaidAttribute(): float
    {
        return (float) ($this->payments_sum_amount ?? $this->payments()->sum('amount'));
    }

    public function getBalanceAttribute(): float
    {
        return $this->status === 'annule' ? 0 : max(0, (float) $this->amount - $this->paid);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function getStatusColorAttribute(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    public function getClientLabelAttribute(): string
    {
        return $this->client_name ?: 'Projet interne';
    }

    /** A new project, filled in from the lead or the quote it comes from. */
    public static function draft(?Lead $lead = null, ?Quote $quote = null): self
    {
        $project = new self(['status' => 'en_cours', 'starts_on' => today()]);
        if ($lead) {
            $project->fill(['lead_id' => $lead->id, 'title' => 'Site de '.$lead->company_name, 'client_name' => $lead->contact_person ?: $lead->company_name, 'client_email' => $lead->contact_email, 'client_phone' => $lead->contact_phone, 'amount' => $lead->estimated_value]);
        }
        if ($quote) {
            $project->fill(['quote_id' => $quote->id, 'title' => $quote->project_type_label.($quote->company ? ' pour '.$quote->company : ''), 'client_name' => $quote->full_name, 'client_email' => $quote->email, 'client_phone' => $quote->phone, 'notes' => $quote->project_description]);
        }

        return $project;
    }

    /** Validation, shared by the admin form and the assistant. */
    public static function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'client_name' => 'nullable|string|max:255',
            'client_email' => 'nullable|email|max:255',
            'client_phone' => 'nullable|string|max:50',
            'amount' => 'nullable|numeric|min:0|max:9999999999',
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'starts_on' => 'nullable|date',
            'due_on' => 'nullable|date',
            'notes' => 'nullable|string|max:5000',
            'lead_id' => 'nullable|exists:leads,id',
            'quote_id' => 'nullable|exists:quotes,id',
        ];
    }

    /** The lead and quote a project comes from follow it: signed, then delivered. Never moves them back. */
    public function advanceOrigin(): void
    {
        if ($this->status === 'annule') {
            return;
        }
        $this->quote?->update(['status' => $this->status === 'livre' ? 'termine' : 'accepte']);
        $order = array_keys(Lead::getStatuses());
        $target = $this->status === 'livre' ? Lead::STATUS_WEBSITE_DELIVERED : Lead::STATUS_CONTRACT_SIGNED;
        if ($this->lead && array_search($this->lead->status, $order) < array_search($target, $order)) {
            $this->lead->update(['status' => $target]);
        }
    }
}
