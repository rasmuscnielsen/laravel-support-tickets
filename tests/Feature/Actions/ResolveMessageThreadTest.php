<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\ResolveMessageThread;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('resolves replies by in reply to and references headers before creating a new ticket', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_message_id' => '<parent@example.com>',
    ]);

    $reply = Message::create([
        'inbox_id' => $inbox->id,
        'direction' => MessageDirection::Inbound,
        'type' => MessageType::Email,
        'parse_status' => MessageParseStatus::Pending,
        'mail_message_id' => '<reply@example.com>',
        'mail_in_reply_to_message_id' => '<parent@example.com>',
        'mail_references' => ['<root@example.com>', '<parent@example.com>'],
        'subject' => 'Re: Where is my order?',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'mail_to' => [['address' => 'support@example.com']],
        'received_at' => now(),
    ]);

    $resolved = app(ResolveMessageThread::class)->handle($reply);

    expect($resolved->is($ticket))->toBeTrue()
        ->and($reply->fresh()->ticket->is($ticket))->toBeTrue()
        ->and($reply->fresh()->parent->is($parent))->toBeTrue()
        ->and($reply->fresh()->thread_confidence)->toBe(1.0);
});

it('resolves replies when a legacy parent message id was stored without brackets', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_message_id' => 'legacy-parent@example.com',
    ]);

    $reply = Message::create([
        'inbox_id' => $inbox->id,
        'direction' => MessageDirection::Inbound,
        'type' => MessageType::Email,
        'parse_status' => MessageParseStatus::Pending,
        'mail_message_id' => '<reply-to-legacy@example.com>',
        'mail_in_reply_to_message_id' => '<legacy-parent@example.com>',
        'mail_references' => ['<legacy-root@example.com>', '<legacy-parent@example.com>'],
        'subject' => 'Re: Where is my order?',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'mail_to' => [['address' => 'support@example.com']],
        'received_at' => now(),
    ]);

    $resolved = app(ResolveMessageThread::class)->handle($reply);

    expect($resolved->is($ticket))->toBeTrue()
        ->and($reply->fresh()->parent->is($parent))->toBeTrue();
});

it('does not resolve messages by subject-only thread key', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);

    SupportTickets::message($ticket, [
        'mail_message_id' => '<first@example.com>',
        'thread_key' => 'where is my order?',
    ]);

    $message = Message::create([
        'inbox_id' => $inbox->id,
        'direction' => MessageDirection::Inbound,
        'type' => MessageType::Email,
        'parse_status' => MessageParseStatus::Pending,
        'mail_message_id' => '<unrelated@example.com>',
        'subject' => 'Re: Where is my order?',
        'thread_key' => 'where is my order?',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'mail_to' => [['address' => 'support@example.com']],
        'received_at' => now(),
    ]);

    $resolved = app(ResolveMessageThread::class)->handle($message);

    expect($resolved)->toBeNull()
        ->and($message->fresh()->ticket_id)->toBeNull()
        ->and($message->fresh()->thread_confidence)->toBeNull();
});
