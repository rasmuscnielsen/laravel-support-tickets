<?php

use DirectoryTree\ImapEngine\Enums\ImapFlag;
use DirectoryTree\ImapEngine\Laravel\Facades\Imap;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use Illuminate\Support\Facades\Mail;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UpsertTicketDraft;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\SenderAuthentication;
use Rasmuscnielsen\LaravelSupportTickets\Jobs\SyncInboxMessages;
use Rasmuscnielsen\LaravelSupportTickets\Models\Inbox;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Workflows\ReceiveInboundMessage;
use Rasmuscnielsen\LaravelSupportTickets\Workflows\SendDraftReply;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

beforeEach(function () {
    config()->set('support-tickets.vectorization.enabled', false);
    config()->set('customer-support.ai_triage.enabled', false);
    config()->set('customer-support.ai_drafts.auto_generate.enabled', false);
});

it('stores the highest imap uid as the inbox sync cursor after polling', function () {
    Imap::fake('default', folders: [
        new FakeFolder('INBOX', messages: [
            new FakeMessage(10, contents: SupportTickets::rawEmail('first-sync@example.com', 'First')),
            new FakeMessage(12, contents: SupportTickets::rawEmail('second-sync@example.com', 'Second')),
        ]),
    ]);

    $inbox = SupportTickets::inbox();

    (new SyncInboxMessages($inbox))->handle(app(ReceiveInboundMessage::class));

    expect($inbox->fresh()->sync_cursor)->toBe('12')
        ->and($inbox->fresh()->last_synced_at)->not->toBeNull()
        ->and(Message::query()->where('mail_provider', 'imap')->count())->toBe(2);
});

it('uses the configured inbox profile', function () {
    config()->set('support-tickets.profiles.default.sender.address', 'support@example.com');
    config()->set('support-tickets.profiles.default.inbound.imap_mailbox', 'configured');
    config()->set('support-tickets.profiles.default.inbound.folders.all', 'Configured Inbox');
    config()->set('support-tickets.profiles.default.inbound.folders.drafts', 'Configured Drafts');

    Imap::fake('configured', folders: [
        new FakeFolder('Configured Inbox', messages: [
            new FakeMessage(15, contents: SupportTickets::rawEmail('profile-sync@example.com', 'Profile')),
        ]),
    ]);

    $inbox = SupportTickets::inbox(['profile' => 'default']);

    (new SyncInboxMessages($inbox))->handle(app(ReceiveInboundMessage::class));

    expect($inbox->fresh()->sync_cursor)->toBe('15')
        ->and(Message::query()->where('mail_message_id', '<profile-sync@example.com>')->exists())->toBeTrue();
});

it('falls back to the last synced timestamp when the inbox cursor is not numeric', function () {
    Imap::fake('default', folders: [
        new FakeFolder('INBOX', messages: [
            new FakeMessage(7, contents: SupportTickets::rawEmail('fallback-sync@example.com', 'Fallback')),
        ]),
    ]);

    $inbox = SupportTickets::inbox([
        'sync_cursor' => 'not-a-uid',
        'last_synced_at' => now()->subDay(),
    ]);

    (new SyncInboxMessages($inbox))->handle(app(ReceiveInboundMessage::class));

    expect($inbox->fresh()->sync_cursor)->toBe('7')
        ->and(Message::query()->where('mail_message_id', '<fallback-sync@example.com>')->exists())->toBeTrue();
});

it('delegates each fetched imap message to the inbound workflow payload', function () {
    Imap::fake('default', folders: [
        new FakeFolder('INBOX', messages: [
            new FakeMessage(21, contents: SupportTickets::rawEmail('delegated-sync@example.com', 'Delegated')),
        ]),
    ]);

    $inbox = SupportTickets::inbox();
    $receiveInboundMessage = Mockery::mock(ReceiveInboundMessage::class);
    $receiveInboundMessage
        ->expects('handle')
        ->once()
        ->withArgs(fn (Inbox $jobInbox, array $payload): bool => $jobInbox->is($inbox)
            && $payload['mail_message_id'] === 'delegated-sync@example.com'
            && $payload['mail_provider'] === 'imap'
            && $payload['mail_folder'] === 'INBOX'
            && $payload['mail_uid'] === 21);

    (new SyncInboxMessages($inbox))->handle($receiveInboundMessage);

    expect($inbox->fresh()->sync_cursor)->toBe('21');
});

it('syncs imap message body semantics without trusting provider html as body html', function () {
    Imap::fake('default', folders: [
        new FakeFolder('INBOX', messages: [
            new FakeMessage(22, contents: implode("\r\n", [
                'From: Jane <jane@example.com>',
                'To: support@example.com',
                'Subject: IMAP HTML',
                'Message-ID: <imap-html@example.com>',
                'Date: Sat, 9 May 2026 10:00:00 +0000',
                'Content-Type: multipart/alternative; boundary="boundary"',
                '',
                '--boundary',
                'Content-Type: text/plain; charset=utf-8',
                '',
                'Hello support',
                '',
                'Can you help?',
                '',
                'Mvh Jane',
                '',
                'On 1 May 2026, Support wrote:',
                '> Earlier thread content',
                '--boundary',
                'Content-Type: text/html; charset=utf-8',
                '',
                '<div>Hello support</div><div>Can you help?</div><blockquote>Earlier thread content</blockquote>',
                '--boundary--',
            ])),
        ]),
    ]);

    $inbox = SupportTickets::inbox();

    (new SyncInboxMessages($inbox))->handle(app(ReceiveInboundMessage::class));

    $content = Message::query()
        ->where('mail_message_id', '<imap-html@example.com>')
        ->firstOrFail()
        ->content;

    expect($content->text)->toBe("Hello support\n\nCan you help?")
        ->and($content->signature_text)->toBe('Mvh Jane')
        ->and($content->quoted_text)->toBe("On 1 May 2026, Support wrote:\n> Earlier thread content")
        ->and($content->full_text)->toContain('Earlier thread content')
        ->and($content->full_html)->toBe('<div>Hello support</div><div>Can you help?</div><blockquote>Earlier thread content</blockquote>')
        ->and($content->html)->toBeNull();
});

it('skips provider draft messages while advancing the sync cursor', function () {
    Imap::fake('default', folders: [
        new FakeFolder('INBOX', messages: [
            new FakeMessage(30, [ImapFlag::Draft->value], SupportTickets::rawEmail('flagged-draft@example.com', 'Draft')),
            new FakeMessage(31, contents: implode("\r\n", [
                'From: Jane <jane@example.com>',
                'To: support@example.com',
                'Subject: Apple Draft',
                'Message-ID: <apple-draft@example.com>',
                'X-Uniform-Type-Identifier: com.apple.mail-draft',
                'Date: Sat, 9 May 2026 10:00:00 +0000',
                'Content-Type: text/plain; charset=utf-8',
                '',
                'Draft',
            ])),
            new FakeMessage(32, contents: SupportTickets::rawEmail('real-sync@example.com', 'Real')),
        ]),
    ]);

    $inbox = SupportTickets::inbox();

    (new SyncInboxMessages($inbox))->handle(app(ReceiveInboundMessage::class));

    expect($inbox->fresh()->sync_cursor)->toBe('32')
        ->and(Message::query()->where('mail_message_id', '<real-sync@example.com>')->exists())->toBeTrue()
        ->and(Message::query()->whereIn('mail_message_id', ['<flagged-draft@example.com>', '<apple-draft@example.com>'])->exists())->toBeFalse();
});

it('skips the configured drafts folder', function () {
    config()->set('support-tickets.profiles.drafts', array_replace_recursive(config('support-tickets.profiles.default'), [
        'inbound' => [
            'folders' => [
                'all' => 'Drafts',
                'drafts' => 'Drafts',
            ],
        ],
    ]));

    Imap::fake('default', folders: [
        new FakeFolder('Drafts', messages: [
            new FakeMessage(40, contents: SupportTickets::rawEmail('folder-draft@example.com', 'Folder Draft')),
        ]),
    ]);

    $inbox = SupportTickets::inbox([
        'profile' => 'drafts',
    ]);

    (new SyncInboxMessages($inbox))->handle(app(ReceiveInboundMessage::class));

    expect($inbox->fresh()->sync_cursor)->toBe('40')
        ->and(Message::query()->where('mail_message_id', '<folder-draft@example.com>')->exists())->toBeFalse();
});

function syncImapEmailFrom(string $from): Message
{
    Imap::fake('default', folders: [
        new FakeFolder('INBOX', messages: [
            new FakeMessage(50, contents: implode("\r\n", [
                'Authentication-Results: mx.google.com; dmarc=fail header.from=example.test',
                "From: {$from}",
                'To: support@example.com',
                'Subject: My order',
                'Message-ID: <encoded-from@example.test>',
                'Date: Sat, 9 May 2026 10:00:00 +0000',
                'Content-Type: text/plain; charset=utf-8',
                '',
                'Hi, where is my order?',
            ])),
        ]),
    ]);

    (new SyncInboxMessages(SupportTickets::inbox()))->handle(app(ReceiveInboundMessage::class));

    return Message::query()->where('mail_message_id', '<encoded-from@example.test>')->firstOrFail();
}

it('imports an encoded From mailbox as a decoded requester that replies can be sent to', function (string $from) {
    $message = syncImapEmailFrom($from);
    $draft = app(UpsertTicketDraft::class)->handle($message->ticket, $message, 'Hi Sofie', null);
    app(SendDraftReply::class)->handle($draft);

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

    expect($message->mail_from)->toEqual([['address' => 'sofie@example.test', 'name' => 'Sofie Sørensen']])
        ->and($message->ticket->only('requester_email', 'requester_name'))->toBe(['requester_email' => 'sofie@example.test', 'requester_name' => 'Sofie Sørensen'])
        ->and($draft->mail_to)->toEqual([['address' => 'sofie@example.test', 'name' => 'Sofie Sørensen']])
        ->and(array_map(fn ($address) => $address->getAddress(), $sent->getTo()))->toBe(['sofie@example.test'])
        ->and($draft->fresh()->status)->toBe(MessageStatus::Sent)
        ->and($message->senderAuthentication())->toBe(SenderAuthentication::Fail);
})->with([
    'whole mailbox encoded' => '=?UTF-8?Q?"Sofie_S=C3=B8rensen"_<sofie@example.test>?=',
    'only display name encoded' => '=?UTF-8?Q?Sofie_S=C3=B8rensen?= <sofie@example.test>',
]);

it('keeps an ambiguous or invalid encoded From mailbox unchanged so a reply cannot pick an address', function (string $from) {
    $message = syncImapEmailFrom($from);
    $draft = app(UpsertTicketDraft::class)->handle($message->ticket, $message, 'Hi', null);

    expect(fn () => app(SendDraftReply::class)->handle($draft))->toThrow(RfcComplianceException::class);

    expect($message->mail_from)->toEqual([['address' => $from, 'name' => '']])
        ->and($message->ticket->requester_email)->toBe($from)
        ->and($draft->fresh()->status)->toBe(MessageStatus::FailedSending)
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toBeEmpty();
})->with([
    'two mailboxes' => '=?UTF-8?Q?"Sofie"_<sofie@example.test>,_"Mads"_<mads@example.test>?=',
    'invalid address' => '=?UTF-8?Q?"Sofie"_<sofie_at_example.test>?=',
]);
