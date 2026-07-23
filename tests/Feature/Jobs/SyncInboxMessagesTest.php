<?php

use DirectoryTree\ImapEngine\Enums\ImapFlag;
use DirectoryTree\ImapEngine\Laravel\Facades\Imap;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use Rasmuscnielsen\LaravelSupportTickets\Jobs\SyncInboxMessages;
use Rasmuscnielsen\LaravelSupportTickets\Models\Inbox;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Workflows\ReceiveInboundMessage;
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
