<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One entry of the journal on a lead, a quote or a project: a call, a message, a meeting, a note. */
class Activity extends Model
{
    /** type => [label, Bootstrap icon] */
    public const TYPES = [
        'appel' => ['Appel', 'telephone'],
        'whatsapp' => ['WhatsApp', 'whatsapp'],
        'email' => ['E-mail', 'envelope'],
        'rdv' => ['Rendez-vous', 'calendar-event'],
        'note' => ['Note', 'sticky'],
    ];

    protected $fillable = ['type', 'body', 'happened_at'];

    protected $casts = ['happened_at' => 'datetime'];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Notes an exchange on a lead, quote or project, from the admin or the assistant.
     * A lead keeps its follow-up on itself, where the list and the day read it: an exchange settles
     * the follow-up that was due and the new date (if any) replaces it. Elsewhere a follow-up is a task.
     */
    public static function record(Lead|Quote|Project $subject, string $type, ?string $body, string $happenedOn, ?string $followUp, ?string $source = null): self
    {
        $at = $happenedOn === today()->toDateString() ? now() : $happenedOn;
        $activity = $subject->activities()->create(['type' => $type, 'body' => $body, 'happened_at' => $at]);

        if ($subject instanceof Lead) {
            $subject->update($type === 'note'
                ? array_filter(['next_follow_up_date' => $followUp])
                : ['last_contact_date' => $at, 'next_follow_up_date' => $followUp]);
        } elseif ($followUp) {
            $subject->tasks()->create(['title' => 'Relancer '.($subject->client_name ?? $subject->full_name ?? $subject->title), 'due_on' => $followUp, 'source' => $source]);
        }

        return $activity;
    }
}
