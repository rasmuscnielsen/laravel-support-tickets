<?php

namespace Rasmuscnielsen\LaravelSupportTickets\ValueObjects;

final readonly class TicketReplySignature
{
    public function __construct(
        public string $text,
        public ?string $html = null,
    ) {}

    public function hasHtml(): bool
    {
        return filled($this->html);
    }
}
