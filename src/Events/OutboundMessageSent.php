<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;

class OutboundMessageSent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Message $message,
        public Message $draft,
    ) {}
}
