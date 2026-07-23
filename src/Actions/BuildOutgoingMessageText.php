<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

class BuildOutgoingMessageText
{
    public function handle(string $text, ?string $signatureText, ?string $quotedText): string
    {
        return collect([$text, $signatureText, $quotedText])
            ->filter(fn (?string $part): bool => filled($part))
            ->implode("\n\n");
    }
}
