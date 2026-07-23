<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Contracts;

use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\ValueObjects\TicketReplySignature;

interface ResolvesTicketReplySignature
{
    public function resolve(Message $message): ?TicketReplySignature;
}
