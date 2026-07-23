<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Workflows\SendDraftReply;

class SendDraft implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Message $draft
    ) {}

    public function handle(SendDraftReply $sendDraftReply): void
    {
        $draft = $this->draft->fresh();

        if (! $draft || ! in_array($draft->status, [MessageStatus::Queued, MessageStatus::FailedSending], true)) {
            return;
        }

        $sendDraftReply->handle($draft);
    }
}
