<?php

namespace Tests\Fixtures;

use Rasmuscnielsen\LaravelSupportTickets\Contracts\ResolvesTicketReplySignature;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketPriority;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Inbox;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;
use Rasmuscnielsen\LaravelSupportTickets\SupportTicketsServiceProvider;

class SupportTicketFixtures
{
    public static function inbox(array $attributes = []): Inbox
    {
        $profile = $attributes['profile'] ?? 'fixture';

        if (! config("support-tickets.profiles.{$profile}")) {
            config()->set("support-tickets.profiles.{$profile}", array_replace_recursive(config('support-tickets.profiles.default', []), [
                'sender' => [
                    'name' => 'Example Support',
                    'address' => 'support@example.com',
                ],
                'inbound' => [
                    'imap_mailbox' => 'default',
                    'folders' => [
                        'all' => 'INBOX',
                        'drafts' => 'Drafts',
                    ],
                ],
                'outbound' => [
                    'driver' => 'mail',
                    'mailer' => null,
                ],
            ]));
        }

        return Inbox::create(array_merge([
            'name' => 'Example support',
            'profile' => $profile,
            'enabled' => true,
        ], $attributes));
    }

    public static function ticket(Inbox $inbox, array $attributes = []): Ticket
    {
        return Ticket::create(array_merge([
            'inbox_id' => $inbox->id,
            'status' => TicketStatus::Open,
            'priority' => TicketPriority::Normal,
            'subject' => 'Where is my order?',
            'requester_email' => 'jane@example.com',
            'requester_name' => 'Jane',
            'opened_at' => now(),
        ], $attributes));
    }

    public static function message(Ticket $ticket, array $attributes = []): Message
    {
        return Message::create(array_merge([
            'inbox_id' => $ticket->inbox_id,
            'ticket_id' => $ticket->id,
            'direction' => MessageDirection::Inbound,
            'type' => MessageType::Email,
            'status' => MessageStatus::Received,
            'parse_status' => MessageParseStatus::Pending,
            'mail_message_id' => '<parent@example.com>',
            'subject' => $ticket->subject,
            'mail_from' => [['address' => $ticket->requester_email, 'name' => $ticket->requester_name]],
            'mail_to' => [['address' => 'support@example.com']],
            'sent_at' => now(),
            'received_at' => now(),
        ], $attributes));
    }

    public static function useSignatureResolver(string $resolver): void
    {
        config()->set('support-tickets.replies.signature_resolver', $resolver);
        app()->forgetInstance(ResolvesTicketReplySignature::class);
        DeterministicTicketReplySignatureResolver::$withHtml = true;

        (new SupportTicketsServiceProvider(app()))->register();
    }

    public static function rawEmail(string $messageId, string $subject): string
    {
        return implode("\r\n", [
            'From: Jane <jane@example.com>',
            'To: support@example.com',
            "Subject: {$subject}",
            "Message-ID: <{$messageId}>",
            'Date: Sat, 9 May 2026 10:00:00 +0000',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'Hello',
        ]);
    }

    public static function rawEmailFixture(string $filename): string
    {
        return file_get_contents(__DIR__."/Emails/{$filename}");
    }
}
