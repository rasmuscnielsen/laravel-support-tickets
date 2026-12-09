<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Workflows;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use LogicException;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Events\OutboundMessageSent;
use Rasmuscnielsen\LaravelSupportTickets\Mail\TicketReplyMail;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Support\InboxConfiguration;
use Throwable;

class SendDraftReply
{
    public function handle(Message $draft, bool $retryOnFailure = true): Message
    {
        $draft->loadMissing(['attachments', 'inbox', 'parent.content', 'ticket', 'content']);

        if ($message = $this->sentMessage($draft)) {
            if ($this->completeDraft($draft, $message)) {
                event(new OutboundMessageSent($message, $draft->refresh()));
            }

            return $message->refresh()->load('content');
        }

        $messageId = $this->stableMessageId($draft);
        $content = $this->sendableContent($draft);

        $draft->forceFill([
            'status' => MessageStatus::Sending,
            'mail_message_id' => $messageId,
        ])->save();

        try {
            $mailer = InboxConfiguration::for($draft->inbox)->mailer();
            $mail = $mailer
                ? Mail::mailer($mailer)->to(collect($draft->mail_to)->pluck('address')->filter()->all())
                : Mail::to(collect($draft->mail_to)->pluck('address')->filter()->all());

            $mail
                ->cc(collect($draft->mail_cc)->pluck('address')->filter()->all())
                ->bcc(collect($draft->mail_bcc)->pluck('address')->filter()->all())
                ->send(new TicketReplyMail($draft->fresh(['attachments', 'inbox', 'content']), $messageId, $content['full_html'], $content['full_text']));
        } catch (Throwable $e) {
            if ($retryOnFailure) {
                $draft->forceFill(['status' => MessageStatus::FailedSending])->save();
            }

            throw $e;
        }

        $sentAt = now();
        $sender = InboxConfiguration::for($draft->inbox)->sender();

        $draft->fill([
            'inbox_id' => $draft->inbox_id,
            'ticket_id' => $draft->ticket_id,
            'direction' => MessageDirection::Outbound,
            'type' => MessageType::Email,
            'status' => MessageStatus::Sent,
            'parse_status' => MessageParseStatus::Parsed,
            'subject' => $draft->subject,
            'mail_from' => [[
                'address' => $sender['address'] ?? null,
                'name' => $sender['name'] ?? null,
            ]],
            'mail_message_id' => $messageId,
            'sent_at' => $draft->sent_at ?? $sentAt,
            'received_at' => $draft->received_at ?? $sentAt,
        ])->save();

        $draft->content()->updateOrCreate([], [
            'text' => $content['text'],
            'html' => $content['html'],
            'full_text' => $content['full_text'],
            'full_html' => $content['full_html'],
            'parser_version' => 'draft',
            'parsed_at' => $sentAt,
        ]);

        if ($this->completeDraft($draft, $draft)) {
            event(new OutboundMessageSent($draft->refresh(), $draft->refresh()));
        }

        return $draft->refresh()->load('content');
    }

    /**
     * @return array{text: ?string, html: ?string, full_text: string, full_html: ?string}
     */
    protected function sendableContent(Message $draft): array
    {
        $content = $draft->content;
        $fullText = (string) $content?->full_text;
        $fullHtml = filled($content?->full_html) ? (string) $content->full_html : null;

        if (blank($fullText) && blank($fullHtml)) {
            throw new LogicException('Draft reply cannot be sent without saved full_text or full_html content.');
        }

        return [
            'text' => filled($content?->text) ? (string) $content->text : null,
            'html' => filled($content?->html) ? (string) $content->html : null,
            'full_text' => $fullText,
            'full_html' => $fullHtml,
        ];
    }

    protected function stableMessageId(Message $draft): string
    {
        if (filled($draft->mail_message_id)) {
            return $draft->mail_message_id;
        }

        return $this->generateMessageId($draft);
    }

    protected function sentMessage(Message $draft): ?Message
    {
        if (filled($draft->mail_message_id) && $draft->status === MessageStatus::Sent) {
            return Message::query()
                ->whereKey($draft->id)
                ->first();
        }

        if ($draft->status !== MessageStatus::Sent) {
            return null;
        }

        return $draft;
    }

    protected function completeDraft(Message $draft, Message $message): bool
    {
        $draft->forceFill([
            'status' => MessageStatus::Sent,
            'sent_at' => $draft->sent_at ?? $message->sent_at ?? now(),
            'mail_message_id' => $message->mail_message_id,
        ])->save();

        $draft->ticket->forceFill([
            'first_response_at' => $draft->ticket->first_response_at ?? $message->sent_at,
            'last_team_response_at' => $message->sent_at,
        ])->save();

        if ($draft->ticket->events()
            ->where('type', TicketEventType::MessageSent->value)
            ->where('message_id', $message->id)
            ->doesntExist()) {
            $draft->ticket->recordEvent(TicketEventType::MessageSent, [
                'message_id' => $message->id,
            ]);

            return true;
        }

        return false;
    }

    protected function generateMessageId(Message $draft): string
    {
        $sender = InboxConfiguration::for($draft->inbox)->sender();
        $domain = Str::after((string) ($sender['address'] ?? ''), '@') ?: parse_url(config('app.url'), PHP_URL_HOST);

        return sprintf('<%s@%s>', (string) Str::uuid(), $domain);
    }
}
