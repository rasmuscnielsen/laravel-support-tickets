<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Rasmuscnielsen\LaravelSupportTickets\Models\Attachment as SupportAttachment;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Support\InboxConfiguration;
use Symfony\Component\Mime\Email;

class TicketReplyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Message $draft,
        public string $messageId,
        public ?string $htmlBody = null,
        public ?string $textBody = null,
    ) {}

    public function envelope(): Envelope
    {
        $sender = InboxConfiguration::for($this->draft->inbox)->sender();

        return new Envelope(
            from: new Address($sender['address'], $sender['name'] ?? null),
            subject: $this->draft->subject,
            using: [
                function (Email $message): void {
                    $html = $this->resolvedHtmlBody();

                    if ($html !== null) {
                        $message->html($html);
                    }

                    $message->text($this->resolvedTextBody());
                },
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->resolvedHtmlBody(),
            text: 'support-tickets::mail.ticket-reply-text',
            with: [
                'text' => $this->resolvedTextBody(),
            ],
        );
    }

    protected function resolvedHtmlBody(): ?string
    {
        $this->draft->loadMissing('content');

        return $this->htmlBody ?? $this->draft->content?->full_html;
    }

    protected function resolvedTextBody(): string
    {
        $this->draft->loadMissing('content');

        return $this->textBody ?? $this->draft->content?->full_text ?? '';
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return $this->draft
            ->loadMissing('attachments')
            ->attachments
            ->filter(fn (SupportAttachment $attachment): bool => ! $attachment->is_inline && filled($attachment->storage_path))
            ->map(fn (SupportAttachment $attachment): Attachment => Attachment::fromStorageDisk(
                $attachment->storage_disk ?: (string) config('support-tickets.attachments.disk', 'local'),
                $attachment->storage_path,
            )
                ->as($attachment->filename ?: 'attachment')
                ->withMime($attachment->mime_type ?: 'application/octet-stream'))
            ->values()
            ->all();
    }

    public function headers(): Headers
    {
        $references = $this->draft->mail_references ?? [];
        $inReplyTo = $this->draft->mail_in_reply_to_message_id;

        return new Headers(
            messageId: trim($this->messageId, '<>'),
            references: collect($references)
                ->map(fn (string $messageId) => trim($messageId, '<>'))
                ->filter()
                ->values()
                ->all(),
            text: collect(['In-Reply-To' => $inReplyTo])
                ->filter()
                ->all(),
        );
    }
}
