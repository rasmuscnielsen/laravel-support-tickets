<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Support;

use Rasmuscnielsen\LaravelSupportTickets\Contracts\RedactsSupportTicketContent;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;

class BasicContentRedactor implements RedactsSupportTicketContent
{
    public function redact(string $content, ?Message $message = null): string
    {
        $content = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu', '[redacted-email]', $content) ?? $content;

        return preg_replace('/(?<!\d)(?:\+?\d[\d\s().-]{6,}\d)(?!\d)/u', '[redacted-phone]', $content) ?? $content;
    }
}
