<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Workflows;

use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Rasmuscnielsen\LaravelSupportTickets\Actions\ParseMessageBody;
use Rasmuscnielsen\LaravelSupportTickets\Actions\ResolveMessageThread;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\SenderAuthentication;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketPriority;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Events\InboundMessageReceived;
use Rasmuscnielsen\LaravelSupportTickets\Events\OutboundMessageSent;
use Rasmuscnielsen\LaravelSupportTickets\Models\Inbox;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;
use Rasmuscnielsen\LaravelSupportTickets\Support\InboxConfiguration;
use Rasmuscnielsen\LaravelSupportTickets\Support\MailAddresses;
use Rasmuscnielsen\LaravelSupportTickets\Support\MessageIds;
use Rasmuscnielsen\LaravelSupportTickets\Support\Utf8;

class ReceiveInboundMessage
{
    public function __construct(
        protected ResolveMessageThread $resolveMessageThread,
        protected ParseMessageBody $parseMessageBody,
    ) {}

    public function handle(Inbox $inbox, array $inboxMessage): Message
    {
        $inboxMessage = Utf8::scrub($inboxMessage);
        $direction = $this->determineDirection($inbox, $inboxMessage);
        $messageId = MessageIds::normalize($inboxMessage['mail_message_id'] ?? null);
        $provider = $inboxMessage['mail_provider'] ?? 'imap';
        $providerMessageId = $inboxMessage['mail_provider_message_id'] ?? null;
        $mailFolder = $inboxMessage['mail_folder'] ?? null;

        $message = $this->findMessage($inbox, $messageId, $provider, $providerMessageId, $mailFolder);
        $isNewMessage = ! $message->exists;

        $message->fill([
            'inbox_id' => $inbox->id,
            'direction' => $direction,
            'type' => $inboxMessage['type'] ?? MessageType::Email,
            'status' => $direction === MessageDirection::Inbound ? MessageStatus::Received : MessageStatus::Sent,
            'parse_status' => MessageParseStatus::Pending,
            'subject' => $inboxMessage['subject'] ?? null,
            'mail_from' => $this->addresses($inboxMessage['mail_from'] ?? []),
            'mail_to' => $this->addresses($inboxMessage['mail_to'] ?? []),
            'mail_cc' => $this->addresses($inboxMessage['mail_cc'] ?? []),
            'mail_bcc' => $this->addresses($inboxMessage['mail_bcc'] ?? []),
            'mail_reply_to' => $this->addresses($inboxMessage['mail_reply_to'] ?? []),
            'mail_in_reply_to_message_id' => $this->nullableMessageId($inboxMessage['mail_in_reply_to_message_id'] ?? null),
            'mail_references' => $this->references($inboxMessage['mail_references'] ?? []),
            'thread_key' => $inboxMessage['thread_key'] ?? $this->threadKey($inboxMessage),
            'mail_provider' => $provider,
            'mail_provider_message_id' => $providerMessageId,
            'mail_folder' => $mailFolder,
            'mail_uid' => $inboxMessage['mail_uid'] ?? null,
            'mail_raw_mime' => $inboxMessage['mail_raw_mime'] ?? null,
            'sent_at' => $this->date($inboxMessage['sent_at'] ?? null),
            'received_at' => $this->date($inboxMessage['received_at'] ?? null) ?? now(),
        ]);
        $message->mail_message_id = $messageId ?? $message->mail_message_id ?? $this->generateMessageId($inbox);

        $message->save();
        $this->storeNormalizedContent($message, $inboxMessage);

        $ticket = $this->resolveMessageThread->handle($message)
            ?? $this->createTicket($inbox, $message);

        $message->forceFill([
            'ticket_id' => $ticket->id,
        ])->save();

        $this->updateTicketState($ticket, $message, $isNewMessage);
        $body = $this->parseMessageBody->handle($message);

        if ($isNewMessage) {
            $ticket->recordEvent(TicketEventType::MessageReceived, [
                'message_id' => $message->id,
                'direction' => $message->direction?->value,
                'text_preview' => Str::limit((string) $body->text, 120),
            ]);

            if ($message->direction === MessageDirection::Inbound) {
                event(new InboundMessageReceived($message));
            } else {
                event(new OutboundMessageSent($message, $message));
            }
        }

        return $message->refresh()->load('ticket', 'content');
    }

    protected function findMessage(Inbox $inbox, ?string $messageId, ?string $provider, ?string $providerMessageId, ?string $mailFolder): Message
    {
        if ($messageId) {
            $message = Message::query()->where('mail_message_id', $messageId)->first();

            if ($message) {
                return $message;
            }
        }

        if ($provider && $providerMessageId) {
            return Message::query()->firstOrNew([
                'inbox_id' => $inbox->id,
                'mail_provider' => $provider,
                'mail_provider_message_id' => $providerMessageId,
                'mail_folder' => $mailFolder,
            ]);
        }

        return new Message;
    }

    protected function createTicket(Inbox $inbox, Message $message): Ticket
    {
        $requester = $message->direction === MessageDirection::Inbound
            ? Arr::first($message->mail_from ?? [])
            : Arr::first($message->mail_to ?? []);

        return Ticket::create([
            'inbox_id' => $inbox->id,
            'status' => TicketStatus::New,
            'priority' => TicketPriority::Normal,
            'subject' => $message->subject,
            'requester_email' => is_array($requester) ? ($requester['address'] ?? null) : null,
            'requester_name' => is_array($requester) ? ($requester['name'] ?? null) : null,
            'opened_at' => $message->received_at ?? now(),
        ]);
    }

    protected function updateTicketState(Ticket $ticket, Message $message, bool $isNewMessage): void
    {
        if ($message->direction === MessageDirection::Inbound) {
            $ticket->forceFill([
                'status' => $this->inboundStatus($ticket, $isNewMessage),
                'last_customer_response_at' => $message->received_at ?? now(),
            ])->save();

            return;
        }

        $ticket->forceFill([
            'first_response_at' => $ticket->first_response_at ?? ($message->sent_at ?? now()),
            'last_team_response_at' => $message->sent_at ?? now(),
        ])->save();
    }

    protected function inboundStatus(Ticket $ticket, bool $isNewMessage): TicketStatus
    {
        if (! $isNewMessage || in_array($ticket->status, [TicketStatus::Closed, TicketStatus::Spam], true)) {
            return $ticket->status;
        }

        return TicketStatus::New;
    }

    protected function determineDirection(Inbox $inbox, array $inboxMessage): MessageDirection
    {
        if (($inboxMessage['direction'] ?? null) instanceof MessageDirection) {
            return $inboxMessage['direction'];
        }

        $from = collect($this->addresses($inboxMessage['mail_from'] ?? []))
            ->pluck('address')
            ->filter()
            ->map(fn (string $address) => mb_strtolower($address))
            ->first();

        // Mail claiming to be from one of our own addresses must not fail authentication to count as ours.
        $isOwnAddress = in_array($from, $inbox->senderAddresses(), true)
            && SenderAuthentication::fromRawMime($inboxMessage['mail_raw_mime'] ?? null, $from) !== SenderAuthentication::Fail;

        return $isOwnAddress ? MessageDirection::Outbound : MessageDirection::Inbound;
    }

    protected function addresses(mixed $addresses): array
    {
        if (is_string($addresses)) {
            return collect(explode(',', $addresses))
                ->map(fn (string $address) => ['address' => trim($address)])
                ->filter(fn (array $address) => $address['address'] !== '')
                ->values()
                ->all();
        }

        return collect(Arr::wrap($addresses))
            ->map(fn (mixed $address) => MailAddresses::repair(is_string($address)
                ? ['address' => trim($address)]
                : [
                    'address' => $address['address'] ?? $address['email'] ?? null,
                    'name' => $address['name'] ?? null,
                ]))
            ->filter(fn (array $address) => filled($address['address']))
            ->values()
            ->all();
    }

    protected function references(mixed $references): array
    {
        if (is_string($references)) {
            $references = preg_split('/\s+/', $references) ?: [];
        }

        return MessageIds::references($references);
    }

    protected function nullableMessageId(?string $messageId): ?string
    {
        return MessageIds::normalize($messageId);
    }

    protected function generateMessageId(Inbox $inbox): string
    {
        $sender = InboxConfiguration::for($inbox)->sender();
        $domain = Str::after((string) ($sender['address'] ?? ''), '@') ?: parse_url(config('app.url'), PHP_URL_HOST);

        return sprintf('<%s@%s>', (string) Str::uuid(), $domain);
    }

    protected function storeNormalizedContent(Message $message, array $inboxMessage): void
    {
        if (blank($inboxMessage['text'] ?? null) && blank($inboxMessage['html'] ?? null)) {
            return;
        }

        $message->content()->updateOrCreate([], [
            'full_text' => $inboxMessage['text'] ?? null,
            'full_html' => $inboxMessage['html'] ?? null,
        ]);
    }

    protected function threadKey(array $inboxMessage): ?string
    {
        $subject = preg_replace('/^\s*(re|sv|aw)\s*:\s*/i', '', (string) ($inboxMessage['subject'] ?? ''));

        return $subject ? Str::of($subject)->lower()->squish()->value() : null;
    }

    protected function date(mixed $value): ?Carbon
    {
        if ($value instanceof CarbonInterface) {
            return Carbon::instance($value);
        }

        return $value ? Carbon::parse($value) : null;
    }
}
