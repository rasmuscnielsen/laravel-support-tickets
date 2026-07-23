<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Contracts;

use Rasmuscnielsen\LaravelSupportTickets\Models\Message;

interface RedactsSupportTicketContent
{
    public function redact(string $content, ?Message $message = null): string;
}
