<?php

namespace App\Jobs;

use App\Models\Lead;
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
            Prospection::send($lead, Prospection::compose($lead, $this->text, $this->ai));
        } catch (Throwable $e) {
            $lead->activities()->create(['type' => 'note', 'body' => \App\Http\Controllers\WhatsAppController::FAILED.$e->getMessage(), 'happened_at' => now()]);
        }
    }
}
