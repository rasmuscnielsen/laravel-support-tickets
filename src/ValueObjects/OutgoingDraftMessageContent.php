<?php

namespace Rasmuscnielsen\LaravelSupportTickets\ValueObjects;

final readonly class OutgoingDraftMessageContent
{
    public function __construct(
        public string $draftText,
        public ?string $draftHtml,
        public string $sentText,
        public ?string $sentHtml,
        public ?string $signatureText = null,
        public ?string $quotedText = null,
        public ?string $editorHtml = null,
    ) {}
}
