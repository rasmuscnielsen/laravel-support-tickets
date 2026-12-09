<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Rasmuscnielsen\LaravelSupportTickets\Contracts\ResolvesTicketReplySignature;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;
use Rasmuscnielsen\LaravelSupportTickets\Support\InboxConfiguration;
use Rasmuscnielsen\LaravelSupportTickets\Support\MessageIds;

class UpsertTicketDraft
{
    public function __construct(
        protected BuildOutgoingDraftMessageContent $buildOutgoingDraftMessageContent,
        protected ResolvesTicketReplySignature $resolvesTicketReplySignature,
    ) {}

    public function handle(Ticket $ticket, ?Message $parentMessage, string $text, ?string $html, array $attributes = [], ?Message $draft = null): Message
    {
        $this->validateParent($ticket, $parentMessage);

        return DB::connection($ticket->getConnectionName())->transaction(function () use ($ticket, $parentMessage, $text, $html, $attributes, $draft): Message {
            if ($draft) {
                Message::lockForUpdate()->findOrFail($draft->id);
                $this->validateDraft($ticket, $draft->refresh());
            }

            $draft = $draft
                ? $this->updateDraft($ticket, $draft, $parentMessage, $attributes)
                : $this->createDraft($ticket, $parentMessage, $attributes);

            $draft->content()->updateOrCreate([], [
                'text' => $text,
                'html' => $html,
                'parser_version' => 'draft',
                'parsed_at' => now(),
            ]);

            $this->updateComposedContent($draft->refresh()->load('content'));

            return $draft->refresh()->load('content');
        });
    }

    protected function createDraft(Ticket $ticket, ?Message $parentMessage, array $attributes): Message
    {
        return $ticket->messages()->create(array_merge([
            'inbox_id' => $ticket->inbox_id,
            'parent_id' => $parentMessage?->id,
            'direction' => MessageDirection::Outbound,
            'type' => MessageType::Email,
            'status' => MessageStatus::Draft,
            'parse_status' => MessageParseStatus::Parsed,
            'subject' => $attributes['subject'] ?? $this->subject($ticket, $parentMessage),
            'mail_from' => $this->senderAddress($ticket),
            'mail_to' => $this->addresses($attributes['mail_to'] ?? ($parentMessage?->mail_from ?: $this->requesterRecipient($ticket))),
            'mail_cc' => $this->addresses($attributes['mail_cc'] ?? []),
            'mail_bcc' => $this->addresses($attributes['mail_bcc'] ?? []),
            'mail_in_reply_to_message_id' => $this->messageIdForHeader($parentMessage),
            'mail_references' => $this->referencesFor($parentMessage),
        ], $this->messageAttributes($attributes)));
    }

    protected function updateDraft(Ticket $ticket, Message $draft, ?Message $parentMessage, array $attributes): Message
    {
        $draft->forceFill([
            'parent_id' => $parentMessage?->id,
            'status' => MessageStatus::Draft,
            'scheduled_send_at' => null,
            'subject' => $draft->subject ?: ($attributes['subject'] ?? $this->subject($ticket, $parentMessage)),
            'mail_from' => $this->senderAddress($ticket),
            'mail_to' => $this->addresses($attributes['mail_to'] ?? ($parentMessage?->mail_from ?: $this->requesterRecipient($ticket))),
            'mail_in_reply_to_message_id' => $this->messageIdForHeader($parentMessage),
            'mail_references' => $this->referencesFor($parentMessage),
        ])->save();

        return $draft;
    }

    protected function updateComposedContent(Message $draft): void
    {
        $content = $this->buildOutgoingDraftMessageContent->handle(
            $draft,
            $this->resolvesTicketReplySignature->resolve($draft),
        );

        $draft->content()->update([
            'text' => $content->draftText,
            'html' => $content->editorHtml,
            'signature_text' => $content->signatureText,
            'quoted_text' => $content->quotedText,
            'full_text' => $content->sentText,
            'full_html' => $content->sentHtml,
            'parser_version' => 'draft',
            'parsed_at' => now(),
        ]);
    }

    protected function validateParent(Ticket $ticket, ?Message $parentMessage): void
    {
        if ($parentMessage && ($parentMessage->ticket_id !== $ticket->id || ! $parentMessage->isEmail() || $parentMessage->direction === MessageDirection::Internal)) {
            throw new InvalidArgumentException('Draft replies must be created from an email message on the ticket.');
        }
    }

    protected function validateDraft(Ticket $ticket, Message $draft): void
    {
        if ($draft->ticket_id !== $ticket->id || $draft->direction !== MessageDirection::Outbound || ! $draft->isEmail() || ! in_array($draft->status, [MessageStatus::Draft, MessageStatus::FailedSending, MessageStatus::Scheduled], true)) {
            throw new InvalidArgumentException('Only editable draft email messages on the ticket can be updated.');
        }
    }

    protected function subject(Ticket $ticket, ?Message $parentMessage): string
    {
        if (! $parentMessage) {
            return $ticket->subject ?? '(No subject)';
        }

        return $this->replySubject($parentMessage->subject ?? $ticket->subject ?? '(No subject)');
    }

    protected function replySubject(string $subject): string
    {
        return Str::of($subject)->lower()->test('/^\s*(re|sv|aw)\s*:/')
            ? $subject
            : "Re: {$subject}";
    }

    protected function referencesFor(?Message $parentMessage): array
    {
        if (! $parentMessage) {
            return [];
        }

        return collect($parentMessage->mail_references)
            ->push($this->messageIdForHeader($parentMessage))
            ->filter()
            ->map(fn (string $messageId): ?string => MessageIds::normalize($messageId))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function messageIdForHeader(?Message $message): ?string
    {
        return MessageIds::normalize($message?->mail_message_id);
    }

    /**
     * @return array<int, array{address: string, name?: string|null}>
     */
    protected function requesterRecipient(Ticket $ticket): array
    {
        return filled($ticket->requester_email)
            ? [['address' => $ticket->requester_email, 'name' => $ticket->requester_name]]
            : [];
    }

    /**
     * @return array<int, array{address: string, name?: string|null}>
     */
    protected function senderAddress(Ticket $ticket): array
    {
        $ticket->loadMissing('inbox');
        $sender = InboxConfiguration::for($ticket->inbox)->sender();

        return $this->addresses([[
            'address' => $sender['address'] ?? null,
            'name' => $sender['name'] ?? null,
        ]]);
    }

    /**
     * @return array<int, array{address: string, name?: string|null}>
     */
    protected function addresses(mixed $addresses): array
    {
        return collect(Arr::wrap($addresses))
            ->map(function (mixed $address): array {
                if (is_string($address)) {
                    return ['address' => trim($address)];
                }

                return [
                    'address' => $address['address'] ?? $address['email'] ?? null,
                    'name' => $address['name'] ?? null,
                ];
            })
            ->filter(fn (array $address): bool => filled($address['address']))
            ->values()
            ->all();
    }

    protected function messageAttributes(array $attributes): array
    {
        return collect($attributes)
            ->except(['mail_from', 'mail_to', 'mail_cc', 'mail_bcc', 'text', 'html'])
            ->all();
    }
}
