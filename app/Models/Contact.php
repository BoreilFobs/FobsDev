<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    protected $fillable = [
        'name',
        'email',
        'subject',
        'message',
        'status',
        'admin_response',
        'read_at',
        'flags',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'flags' => 'array',
    ];

    /** Messages MessageFilter found nothing wrong with. */
    public function scopeImportant($query)
    {
        return $query->whereNull('flags');
    }

    public function scopeOther($query)
    {
        return $query->whereNotNull('flags');
    }

    public const STATUSES = ['nouveau' => 'Nouveau', 'lu' => 'Lu', 'repondu' => 'Répondu'];

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? 'Répondu';
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'nouveau' => 'accent',
            'lu' => 'secondary',
            default => 'success',
        };
    }

    public function markAsRead()
    {
        // only a new message becomes "lu"; opening an answered one keeps it answered
        if ($this->status !== 'nouveau') {
            return;
        }
        $oldStatus = $this->status;
        
        $this->update([
            'status' => 'lu',
            'read_at' => now()
        ]);

        // Send notification if status changed
        if ($oldStatus !== 'lu') {
            try {
                $firebase = app(\App\Services\FirebaseService::class);
                $firebase->notifyContactStatusUpdate($this, $oldStatus, 'lu');
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Failed to send contact status notification: ' . $e->getMessage());
            }
        }
    }
}
