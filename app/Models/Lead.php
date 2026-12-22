<?php

namespace App\Models;

use App\Models\Concerns\HasWork;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    use HasFactory, HasWork, SoftDeletes;

    // Status constants
    const STATUS_NOT_TOUCHED = 'not_touched';
    const STATUS_ANALYZED = 'analyzed';
    const STATUS_EMAIL_SENT = 'email_sent';
    const STATUS_RESPONSE_RECEIVED = 'response_received';
    const STATUS_RDV_BOOKED = 'rdv_booked';
    const STATUS_CONTRACT_SIGNED = 'contract_signed';
    const STATUS_WEBSITE_DELIVERED = 'website_delivered';

    // Priority constants
    const PRIORITY_LOW = 'low';
    const PRIORITY_MEDIUM = 'medium';
    const PRIORITY_HIGH = 'high';

    protected $fillable = [
        'maps_link',
        'company_name',
        'website_url',
        'category',
        'description',
        'status',
        'priority',
        'contact_person',
        'contact_email',
        'contact_phone',
        'estimated_value',
        'notes',
        'last_contact_date',
        'next_follow_up_date',
        'assigned_to',
        'assistant',
        'assistant_question',
        'assistant_question_id',
        'assistant_asked_at',
        'tags',
    ];

    protected $casts = [
        'estimated_value' => 'decimal:2',
        'last_contact_date' => 'date',
        'next_follow_up_date' => 'date',
        'assistant' => 'boolean',
        'assistant_asked_at' => 'datetime',
        'tags' => 'array',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Get the user assigned to this lead
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Scope to filter by status
     */
    /** Leads with a WhatsApp conversation, latest message first; last_at is that message's time. */
    public function scopeInConversation($query)
    {
        $last = Activity::where('subject_type', 'lead')->where('type', 'whatsapp')->selectRaw('subject_id, max(happened_at) as last_at')->groupBy('subject_id');

        return $query->joinSub($last, 'last', 'last.subject_id', '=', 'leads.id')->orderByDesc('last.last_at')->orderByDesc('leads.id')->select('leads.*', 'last.last_at');
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope to filter by category
     */
    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope to filter by priority
     */
    public function scopeByPriority($query, $priority)
    {
        return $query->where('priority', $priority);
    }

    /**
     * Scope for leads that need follow-up
     */
    public function scopeNeedsFollowUp($query)
    {
        return $query->whereNotNull('next_follow_up_date')
                     ->whereDate('next_follow_up_date', '<=', now());
    }

    /**
     * Scope for high priority leads
     */
    public function scopeHighPriority($query)
    {
        return $query->where('priority', self::PRIORITY_HIGH);
    }

    /**
     * Scope for assigned to specific user
     */
    public function scopeAssignedTo($query, $userId)
    {
        return $query->where('assigned_to', $userId);
    }

    /**
     * Get human-readable status label
     */
    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            self::STATUS_NOT_TOUCHED => 'Pas contacté',
            self::STATUS_ANALYZED => 'Analysé',
            self::STATUS_EMAIL_SENT => 'Message envoyé',
            self::STATUS_RESPONSE_RECEIVED => 'Réponse reçue',
            self::STATUS_RDV_BOOKED => 'Rendez-vous pris',
            self::STATUS_CONTRACT_SIGNED => 'Contrat signé',
            self::STATUS_WEBSITE_DELIVERED => 'Site livré',
            default => ucfirst(str_replace('_', ' ', $this->status)),
        };
    }

    /**
     * Get priority label
     */
    public function getPriorityLabelAttribute(): string
    {
        return match($this->priority) {
            self::PRIORITY_LOW => 'Basse',
            self::PRIORITY_MEDIUM => 'Moyenne',
            self::PRIORITY_HIGH => 'Haute',
            default => ucfirst($this->priority),
        };
    }

    /**
     * Check if follow-up is overdue
     */
    public function getIsOverdueAttribute(): bool
    {
        if (!$this->next_follow_up_date) {
            return false;
        }
        
        return $this->next_follow_up_date->isPast();
    }

    /**
     * Get status color for badges
     */
    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            // colour only where it asks for attention: they answered, a meeting is set, signed or delivered
            self::STATUS_RESPONSE_RECEIVED, self::STATUS_RDV_BOOKED => 'primary',
            self::STATUS_CONTRACT_SIGNED, self::STATUS_WEBSITE_DELIVERED => 'success',
            default => 'secondary',
        };
    }

    /**
     * Get priority color for badges
     */
    public function getPriorityColorAttribute(): string
    {
        return match($this->priority) {
            self::PRIORITY_HIGH => 'warning',
            default => 'secondary',
        };
    }

    /**
     * Get all available statuses
     */
    /** Moves the lead to $status when that step is further along; never back. */
    public function advanceTo(string $status): void
    {
        $order = array_keys(self::getStatuses());
        if (array_search($this->status, $order) < array_search($status, $order)) {
            $this->update(['status' => $status]);
        }
    }

    public static function getStatuses(): array
    {
        return [
            self::STATUS_NOT_TOUCHED => 'Pas contacté',
            self::STATUS_ANALYZED => 'Analysé',
            self::STATUS_EMAIL_SENT => 'Message envoyé',
            self::STATUS_RESPONSE_RECEIVED => 'Réponse reçue',
            self::STATUS_RDV_BOOKED => 'Rendez-vous pris',
            self::STATUS_CONTRACT_SIGNED => 'Contrat signé',
            self::STATUS_WEBSITE_DELIVERED => 'Site livré',
        ];
    }

    /**
     * Get all available priorities
     */
    public static function getPriorities(): array
    {
        return [
            self::PRIORITY_LOW => 'Basse',
            self::PRIORITY_MEDIUM => 'Moyenne',
            self::PRIORITY_HIGH => 'Haute',
        ];
    }

    /**
     * Get common categories
     */
    public static function getCategories(): array
    {
        return [
            'restaurant' => 'Restaurant',
            'cafe' => 'Café',
            'hotel' => 'Hôtel',
            'bar' => 'Bar',
            'spa' => 'Spa',
            'retail' => 'Commerce',
            'salon' => 'Salon de beauté',
            'photo' => 'Photographe',
            'service' => 'Service',
            'other' => 'Autre',
        ];
    }
}
