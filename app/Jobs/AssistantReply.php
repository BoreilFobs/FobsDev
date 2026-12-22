<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\Assistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** The assistant's next turn in a lead's conversation, after the lead's message $after. Never retried: a failure goes to the owner. */
class AssistantReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85; // under the database queue's retry_after (90 s); a turn takes well under a minute

    public function __construct(public int $leadId, public int $after) {}

    public function handle(): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead || ! Assistant::enabled() || ! $lead->assistant || $lead->assistant_question) {
            return; // deleted, switched off, or waiting on the owner
        }
        if ($lead->activities()->where('type', 'whatsapp')->where('body', 'like', 'Reçu : %')->where('id', '>', $this->after)->exists()) {
            return; // the lead wrote again: that message's own turn answers both
        }
        if (! Assistant::open(now())) {
            self::dispatch($this->leadId, $this->after)->delay(Assistant::slot(now()));

            return;
        }
        try {
            Assistant::reply($lead);
        } catch (Throwable $e) {
            Assistant::failed($lead, $e->getMessage());
        }
    }
}
