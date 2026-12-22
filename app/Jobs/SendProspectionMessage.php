<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\Assistant;
use App\Services\Prospection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** One WhatsApp message of a batch (Prospection::queue). A failure is written in the lead's journal, never retried. */
class SendProspectionMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $leadId, public ?string $text = null, public bool $ai = false) {}

    public function handle(): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead) {
            return; // deleted while waiting
        }
        try {
            $text = Prospection::compose($lead, $this->text, $this->ai);
            // the assistant's opener goes line by line, as separate messages ("Bonjour", then "J'espère que vous allez bien.")
            foreach ($this->text !== null && $this->text === Assistant::opener() ? preg_split('/\R+/', trim($text)) : [$text] as $part) {
                Prospection::send($lead, $part);
            }
            if ($lead->refresh()->assistant) { // the assistant's conversation: it follows up if nobody answers
                Assistant::scheduleFollowUp($lead, (int) $lead->activities()->where('type', 'whatsapp')->max('id'), 1);
            }
        } catch (Throwable $e) {
            $lead->activities()->create(['type' => 'note', 'body' => \App\Http\Controllers\WhatsAppController::FAILED.$e->getMessage(), 'happened_at' => now()]);
        }
    }
}
