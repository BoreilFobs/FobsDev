<?php

namespace App\Jobs;

use App\Models\Activity;
use App\Models\Lead;
use App\Services\Assistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Follow-up $step (1: the same day, 2: days later) to a lead who has said nothing since the assistant's message $after. */
class AssistantFollowUp implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85; // under the database queue's retry_after (90 s)

    public function __construct(public int $leadId, public int $after, public int $step) {}

    public function handle(): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead || ! Assistant::enabled() || ! Assistant::followUps() || ! $lead->assistant || $lead->assistant_question) {
            return; // deleted, switched off, or waiting on the owner
        }
        if ((int) $lead->activities()->where('type', 'whatsapp')->max('id') !== $this->after) {
            return; // the lead answered, or someone else wrote since
        }
        if (! Assistant::open(now())) {
            self::dispatch($this->leadId, $this->after, $this->step)->delay(Assistant::slot(now()));

            return;
        }
        $sent = Activity::find($this->after);
        if ($this->step === 1 && $sent && $sent->happened_at->lt(now()->subDay())) {
            Assistant::scheduleFollowUp($lead, $this->after, 2, $sent->happened_at); // its hours kept it past the same day

            return;
        }
        try {
            Assistant::followUp($lead, $this->step);
        } catch (Throwable $e) {
            Assistant::failed($lead, $e->getMessage());
        }
    }
}
