<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Support\HtmlSanitizer;
use Rasmuscnielsen\LaravelSupportTickets\ValueObjects\QuotedMessageContent;

class BuildQuotedMessageContent
{
    public function __construct(
        protected ExtractHtmlBody $extractHtmlBody,
    ) {}

    public function handle(?Message $parentMessage): QuotedMessageContent
    {
        $parentMessage?->loadMissing('content');

        return new QuotedMessageContent(
            html: $this->html($parentMessage),
            text: $this->text($parentMessage),
        );
    }

    protected function html(?Message $parentMessage): ?string
    {
        $html = $this->parentFullHtml($parentMessage);
        $body = trim($html === null
            ? nl2br(e((string) $this->parentFullText($parentMessage)))
            : HtmlSanitizer::sanitize($this->extractHtmlBody->handle($html)));

        if ($body === '') {
            return null;
        }

        $attribution = e($this->attribution($parentMessage));

        return '<blockquote type="cite" class="support-quoted-parent" data-support-quoted-parent="true"><p class="support-quote-attribution" data-support-quote-attribution="true">'.$attribution.'</p><p></p>'.$body.'</blockquote>';
    }

    protected function text(?Message $parentMessage): ?string
    {
        $text = $this->parentFullText($parentMessage);

        if ($text === null) {
            return null;
        }

        $quote = collect(preg_split('/\R/u', $text) ?: [])
            ->map(fn (string $line): string => '> '.$line)
            ->implode("\n");

        return "{$this->attribution($parentMessage)}\n\n{$quote}";
    }

    protected function parentFullHtml(?Message $parentMessage): ?string
    {
        $html = trim((string) $parentMessage?->content?->full_html);

        return $html !== '' ? $html : null;
    }

    protected function parentFullText(?Message $parentMessage): ?string
    {
        $text = trim((string) $parentMessage?->content?->full_text);

        return $text !== '' ? $text : null;
    }

    protected function attribution(?Message $message): string
    {
        $sender = $message?->firstFromName() ?: $message?->firstFromAddress() ?: trans('support-tickets::replies.unknown_sender');
        $sentAt = $message?->sent_at ?? $message?->received_at ?? $message?->created_at;

        return trans('support-tickets::replies.quoted_parent_attribution', [
            'date' => $sentAt->timezone(config('app.timezone'))->format(config('support-tickets.replies.quote_attribution_date_format', 'd/m/Y H.i')),
            'sender' => $sender,
        ]);
    }
}
