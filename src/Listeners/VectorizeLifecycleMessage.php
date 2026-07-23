<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Rasmuscnielsen\LaravelSupportTickets\Actions\VectorizeTicketConversation;
use Rasmuscnielsen\LaravelSupportTickets\Events\InboundMessageReceived;
use Rasmuscnielsen\LaravelSupportTickets\Events\OutboundMessageSent;

class VectorizeLifecycleMessage implements ShouldQueue
{
    public function shouldQueue(InboundMessageReceived|OutboundMessageSent $event): bool
    {
        return config('support-tickets.vectorization.enabled', false);
    }

    public function handle(InboundMessageReceived|OutboundMessageSent $event): void
    {
        app(VectorizeTicketConversation::class)->handle($event->message->ticket);
    }
}
