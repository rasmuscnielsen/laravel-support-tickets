<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Events\InboundMessageReceived;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;
use Rasmuscnielsen\LaravelSupportTickets\Workflows\ReceiveInboundMessage;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

beforeEach(function () {
    config()->set('support-tickets.vectorization.enabled', false);
    config()->set('customer-support.ai_triage.enabled', false);
    config()->set('customer-support.ai_drafts.auto_generate.enabled', false);
});

it('ingests a new inbound inbox message into a ticket and parsed message body', function () {
    $inbox = SupportTickets::inbox();

    Event::fake([InboundMessageReceived::class]);

    $message = app(ReceiveInboundMessage::class)->handle($inbox, [
        'mail_message_id' => '<new@example.com>',
        'subject' => 'Where is my order?',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'mail_to' => [['address' => 'support@example.com']],
        'text' => "Hello\n\nWhere is my order?\n\nMvh Jane\n\nOn 1 May 2026, Support wrote:\n> Earlier thread content",
        'html' => '<div>Hello</div><div>Where is my order?</div><blockquote>Earlier thread content</blockquote>',
        'sent_at' => now(),
        'received_at' => now(),
        'mail_folder' => 'INBOX',
        'mail_uid' => '123',
    ]);

    expect($message->ticket)->toBeInstanceOf(Ticket::class)
        ->and($message->ticket->status)->toBe(TicketStatus::New)
        ->and($message->ticket->requester_email)->toBe('jane@example.com')
        ->and($message->direction)->toBe(MessageDirection::Inbound)
        ->and($message->mail_message_id)->toBe('<new@example.com>')
        ->and($message->content->text)->toBe("Hello\n\nWhere is my order?")
        ->and($message->content->signature_text)->toBe('Mvh Jane')
        ->and($message->content->quoted_text)->toBe("On 1 May 2026, Support wrote:\n> Earlier thread content")
        ->and($message->content->full_text)->toBe("Hello\n\nWhere is my order?\n\nMvh Jane\n\nOn 1 May 2026, Support wrote:\n> Earlier thread content")
        ->and($message->content->full_html)->toBe('<div>Hello</div><div>Where is my order?</div><blockquote>Earlier thread content</blockquote>')
        ->and($message->content->html)->toBeNull()
        ->and($message->ticket->events()->where('type', TicketEventType::MessageReceived)->exists())->toBeTrue();

    Event::assertDispatched(
        InboundMessageReceived::class,
        fn (InboundMessageReceived $event): bool => $event->message->is($message)
            && $event->message->content()->exists()
            && $event->message->ticket->events()->where('type', TicketEventType::MessageReceived)->exists()
    );
});

it('preserves outbound inbox imports from known sender addresses', function () {
    $inbox = SupportTickets::inbox();

    Event::fake([InboundMessageReceived::class]);

    $message = app(ReceiveInboundMessage::class)->handle($inbox, [
        'mail_message_id' => '<outbound-import@example.com>',
        'subject' => 'Re: Where is my order?',
        'mail_from' => [['address' => 'support@example.com', 'name' => 'Support']],
        'mail_to' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'text' => 'Your order is on the way.',
        'sent_at' => now(),
        'received_at' => now(),
        'mail_folder' => 'Sent',
        'mail_uid' => '456',
    ]);

    expect($message->direction)->toBe(MessageDirection::Outbound)
        ->and($message->ticket->status)->toBe(TicketStatus::New)
        ->and($message->ticket->first_response_at)->not->toBeNull()
        ->and($message->ticket->last_team_response_at)->not->toBeNull();

    Event::assertNotDispatched(InboundMessageReceived::class);
});

it('vectorizes newly ingested inbound imap messages when enabled', function () {
    config()->set('support-tickets.vectorization.enabled', true);
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    $message = app(ReceiveInboundMessage::class)->handle(SupportTickets::inbox(), [
        'mail_message_id' => '<vectorized-inbound@example.com>',
        'subject' => 'Missing book',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'mail_to' => [['address' => 'support@example.com']],
        'text' => 'Can you help me find the book?',
        'sent_at' => now(),
        'received_at' => now(),
        'mail_provider' => 'imap',
        'mail_provider_message_id' => 'inbound-embedding',
        'mail_folder' => 'INBOX',
    ]);

    $embedding = Embedding::query()->sole();

    expect($embedding->chunk_type)->toBe(EmbeddingChunkType::TicketConversation)
        ->and($embedding->ticket->is($message->ticket))->toBeTrue()
        ->and($embedding->content)->toBe("Missing book\n\nCan you help me find the book?");
});

it('vectorizes newly ingested outbound imap messages when enabled', function () {
    config()->set('support-tickets.vectorization.enabled', true);
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    $message = app(ReceiveInboundMessage::class)->handle(SupportTickets::inbox(), [
        'mail_message_id' => '<vectorized-outbound@example.com>',
        'subject' => 'Re: Missing book',
        'mail_from' => [['address' => 'support@example.com', 'name' => 'Support']],
        'mail_to' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'text' => 'The book is available now.',
        'sent_at' => now(),
        'received_at' => now(),
        'mail_provider' => 'imap',
        'mail_provider_message_id' => 'outbound-embedding',
        'mail_folder' => 'Sent',
    ]);

    $embedding = Embedding::query()->sole();

    expect($message->direction)->toBe(MessageDirection::Outbound)
        ->and($embedding->chunk_type)->toBe(EmbeddingChunkType::TicketConversation)
        ->and($embedding->ticket->is($message->ticket))->toBeTrue()
        ->and($embedding->content)->toBe("Re: Missing book\n\nThe book is available now.");
});

it('does not reopen closed or spam tickets during inbound package ingestion', function (TicketStatus $status) {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, ['status' => $status]);
    $parent = SupportTickets::message($ticket, [
        'mail_message_id' => '<existing-thread@example.com>',
    ]);

    Event::fake([InboundMessageReceived::class]);

    $message = app(ReceiveInboundMessage::class)->handle($inbox, [
        'mail_message_id' => '<follow-up@example.com>',
        'subject' => 'Re: Where is my order?',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'mail_to' => [['address' => 'support@example.com']],
        'mail_in_reply_to_message_id' => $parent->mail_message_id,
        'text' => 'Follow up',
        'sent_at' => now(),
        'received_at' => now(),
    ]);

    expect($message->ticket->is($ticket))->toBeTrue()
        ->and($ticket->fresh()->status)->toBe($status)
        ->and($ticket->fresh()->last_customer_response_at)->not->toBeNull();
})->with([
    TicketStatus::Closed,
    TicketStatus::Spam,
]);

it('uses provider message identity to make inbox ingestion idempotent without canonical message ids', function () {
    $inbox = SupportTickets::inbox();

    Event::fake([InboundMessageReceived::class]);

    $payload = [
        'subject' => 'Missing message id',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'mail_to' => [['address' => 'support@example.com']],
        'text' => 'Hello support',
        'sent_at' => now(),
        'received_at' => now(),
        'mail_provider' => 'imap',
        'mail_provider_message_id' => '123',
        'mail_folder' => 'INBOX',
        'mail_uid' => '123',
    ];

    $first = app(ReceiveInboundMessage::class)->handle($inbox, $payload);
    $second = app(ReceiveInboundMessage::class)->handle($inbox, $payload + [
        'mail_message_id' => '<canonical@example.com>',
    ]);

    expect($second->id)->toBe($first->id)
        ->and($second->mail_message_id)->toBe('<canonical@example.com>')
        ->and(Message::query()->where('mail_provider', 'imap')->where('mail_provider_message_id', '123')->count())->toBe(1)
        ->and($second->ticket->events()->where('type', TicketEventType::MessageReceived)->count())->toBe(1);

    Event::assertDispatched(InboundMessageReceived::class, 1);
});

it('scopes provider message identity to the inbox folder', function () {
    $inbox = SupportTickets::inbox();

    $payload = [
        'subject' => 'Folder-local uid',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'mail_to' => [['address' => 'support@example.com']],
        'text' => 'Hello support',
        'sent_at' => now(),
        'received_at' => now(),
        'mail_provider' => 'imap',
        'mail_provider_message_id' => '123',
        'mail_uid' => '123',
    ];

    $first = app(ReceiveInboundMessage::class)->handle($inbox, $payload + ['mail_folder' => 'INBOX']);
    $second = app(ReceiveInboundMessage::class)->handle($inbox, $payload + ['mail_folder' => 'Archive']);

    expect($second->id)->not->toBe($first->id)
        ->and(Message::query()->where('mail_provider', 'imap')->where('mail_provider_message_id', '123')->count())->toBe(2);
});

it('scrubs invalid utf8 before storing inbox messages', function () {
    $inbox = SupportTickets::inbox();

    $message = app(ReceiveInboundMessage::class)->handle($inbox, [
        'mail_message_id' => '<invalid-inbox-message@example.com>',
        'subject' => "K\xe6rlig hilsen",
        'mail_from' => [['address' => 'lotte@example.com', 'name' => "Lotte \xe6rl"]],
        'mail_to' => [['address' => 'support@example.com']],
        'text' => "K\xe6rlig hilsen",
        'mail_raw_mime' => implode("\r\n", [
            'From: Lotte <lotte@example.com>',
            'To: support@example.com',
            'Subject: Encoding',
            'Content-Type: text/plain; charset=utf-8',
            '',
            "K\xe6rlig hilsen",
        ]),
        'sent_at' => now(),
        'received_at' => now(),
    ]);

    expect(mb_check_encoding($message->subject, 'UTF-8'))->toBeTrue()
        ->and(mb_check_encoding($message->mail_from[0]['name'], 'UTF-8'))->toBeTrue()
        ->and(mb_check_encoding($message->mail_raw_mime, 'UTF-8'))->toBeTrue()
        ->and(mb_check_encoding($message->content->text, 'UTF-8'))->toBeTrue();
});

it('ingests messages with subjects longer than 255 characters', function () {
    $subject = 'Why has my order not shipped yet? '.str_repeat('I have been waiting for a whole week. ', 12);

    $message = app(ReceiveInboundMessage::class)->handle(SupportTickets::inbox(), [
        'mail_message_id' => '<long-subject@example.com>',
        'subject' => $subject,
        'mail_from' => [['address' => 'anna@example.com']],
        'mail_to' => [['address' => 'support@example.com']],
        'text' => 'Where is my order?',
        'mail_folder' => 'INBOX',
        'mail_uid' => '789',
    ]);

    expect(mb_strlen($subject))->toBeGreaterThan(255)
        ->and($message->subject)->toBe($subject)
        ->and($message->ticket->subject)->toBe($subject)
        ->and($message->thread_key)->toBe(Str::of($subject)->lower()->squish()->value());
});

it('treats mail claiming to be from the inbox address as inbound unless Google authenticated it', function (string $dmarc, MessageDirection $expected) {
    Event::fake([InboundMessageReceived::class]);

    $message = app(ReceiveInboundMessage::class)->handle(SupportTickets::inbox(), [
        'mail_message_id' => "<own-address-{$dmarc}@example.com>",
        'subject' => 'Please change my bank account',
        'mail_from' => [['address' => 'support@example.com', 'name' => 'Support']],
        'mail_to' => [['address' => 'support@example.com']],
        'text' => 'Send the payout to DK12 3456.',
        'mail_raw_mime' => "Authentication-Results: mx.google.com; spf=softfail smtp.mailfrom=example.com; dmarc={$dmarc} header.from=example.com\r\nFrom: Support <support@example.com>\r\n\r\nSend the payout to DK12 3456.",
        'mail_folder' => 'INBOX',
        'mail_uid' => "own-{$dmarc}",
    ]);

    expect($message->direction)->toBe($expected);
})->with([
    'spoofed' => ['fail', MessageDirection::Inbound],
    'authenticated' => ['pass', MessageDirection::Outbound],
]);

it('ingests messages whose thread key is too long for a btree index', function () {
    $subject = collect(range(1, 65))->map(fn (int $i) => hash('sha256', (string) $i))->implode(' ');

    $message = app(ReceiveInboundMessage::class)->handle(SupportTickets::inbox(), [
        'mail_message_id' => '<huge-subject@example.com>',
        'subject' => $subject,
        'mail_from' => [['address' => 'anna@example.com']],
        'mail_to' => [['address' => 'support@example.com']],
        'text' => 'Hello',
        'mail_folder' => 'INBOX',
        'mail_uid' => '790',
    ]);

    expect(strlen($message->thread_key))->toBeGreaterThan(2704);
});
