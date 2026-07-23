<?php

namespace Rasmuscnielsen\LaravelSupportTickets\ValueObjects;

final readonly class QuotedMessageContent
{
    public function __construct(
        public ?string $html,
        public ?string $text,
    ) {}
}
