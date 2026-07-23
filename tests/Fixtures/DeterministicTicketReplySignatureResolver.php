<?php

namespace Tests\Fixtures;

use Rasmuscnielsen\LaravelSupportTickets\Contracts\ResolvesTicketReplySignature;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\ValueObjects\TicketReplySignature;

class DeterministicTicketReplySignatureResolver implements ResolvesTicketReplySignature
{
    public static bool $withHtml = true;

    public function resolve(Message $message): ?TicketReplySignature
    {
        return new TicketReplySignature(
            text: "Regards\nJohn",
            html: self::$withHtml ? '<p>Regards</p><p><strong>John</strong></p>' : null,
        );
    }
}
