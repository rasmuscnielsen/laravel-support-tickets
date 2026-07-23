<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;

class InboundMessageReceived
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Message $message,
    ) {}
}
