<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\Assistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** The assistant's next turn in a lead's conversation, after the lead's message $after, or after the owner's answer ($owner). Never retried: a failure goes to the owner. */
class AssistantReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85; // under the database queue's retry_after (90 s); a turn takes well under a minute

    public bool $owner = false; // declared with its default, not promoted: replies queued before it existed still read false

    public bool $retry = false;

    public function __construct(public int $leadId, public int $after, bool $owner = false)
    {
        $this->owner = $owner;
    }

    public function handle(): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead || ! Assistant::enabled() || ! $lead->assistant) {
            return; // deleted or switched off; a question waiting on the owner does not stop the conversation
        }
        if ($lead->activities()->where('type', 'whatsapp')->where('body', 'like', 'Reçu : %')->where('id', '>', $this->after)->exists()) {
            return; // the lead wrote again: that message's own turn answers both
        }
        if (! Assistant::open(now())) {
            self::dispatch($this->leadId, $this->after, $this->owner)->delay(Assistant::slot(now()));

            return;
        }
        $before = (int) $lead->activities()->max('id');
        try {
            Assistant::reply($lead, $this->owner ? Assistant::AFTER_OWNER : '');
        } catch (Throwable $e) {
            $sentSome = $lead->activities()->where('id', '>', $before)->where('body', 'like', 'Envoyé par l’assistant : %')->exists();
            if (! $this->retry && ! $sentSome) { // nothing went out (the AI or the phone hiccuped): once more, a few seconds later
                $again = new self($this->leadId, $this->after, $this->owner);
                $again->retry = true;
                dispatch($again->delay(now()->addSeconds(15)));

                return;
            }
            Assistant::failed($lead, $e->getMessage());
        }
    }
}
