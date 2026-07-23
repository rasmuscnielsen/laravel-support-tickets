<?php

use Illuminate\Support\Facades\Event;
use Rasmuscnielsen\LaravelSupportTickets\Contracts\RedactsSupportTicketContent;
use Rasmuscnielsen\LaravelSupportTickets\Contracts\ResolvesTicketReplySignature;
use Rasmuscnielsen\LaravelSupportTickets\Events\InboundMessageReceived;
use Rasmuscnielsen\LaravelSupportTickets\Events\OutboundMessageSent;
use Rasmuscnielsen\LaravelSupportTickets\Listeners\VectorizeLifecycleMessage;
use Rasmuscnielsen\LaravelSupportTickets\Support\BasicContentRedactor;
use Rasmuscnielsen\LaravelSupportTickets\Support\NullTicketReplySignatureResolver;
use Rasmuscnielsen\LaravelSupportTickets\SupportTicketsServiceProvider;
use Tests\Fixtures\DeterministicTicketReplySignatureResolver;
use Tests\Fixtures\PackageLifecycleListener;

beforeEach(function () {
    config()->set('support-tickets.vectorization.enabled', false);
    config()->set('support-tickets.vectorization.provider', null);
    config()->set('support-tickets.vectorization.model', null);
});

it('binds package defaults from support ticket configuration', function () {
    config()->set('support-tickets.replies.signature_resolver', NullTicketReplySignatureResolver::class);
    app()->forgetInstance(ResolvesTicketReplySignature::class);

    expect(app(RedactsSupportTicketContent::class))->toBeInstanceOf(BasicContentRedactor::class)
        ->and(app(ResolvesTicketReplySignature::class))->toBeInstanceOf(NullTicketReplySignatureResolver::class)
        ->and(config('support-tickets.replies.signature_resolver'))->toBe(NullTicketReplySignatureResolver::class)
        ->and(config('support-tickets.attachments.disk'))->toBe('local')
        ->and(config('support-tickets.attachments.allowed_mime_types'))->toContain('image/png')
        ->and(config('support-tickets.auto_close_resolved_tickets.enabled'))->toBeTrue()
        ->and(config('support-tickets.auto_close_resolved_tickets.after_days'))->toBe(7)
        ->and(config('support-tickets.profiles.default.inbound.folders.all'))->toBe('INBOX')
        ->and(config('support-tickets.profiles.default.inbound.imap_mailbox'))->toBe('default')
        ->and(config('support-tickets.profiles.default.outbound.driver'))->toBe('mail')
        ->and(config('support-tickets.vectorization.enabled'))->toBeFalse()
        ->and(config('support-tickets.vectorization.provider'))->toBeNull()
        ->and(config('support-tickets.vectorization.model'))->toBeNull()
        ->and(config('support-tickets.listeners'))->toHaveKeys([
            InboundMessageReceived::class,
            OutboundMessageSent::class,
        ])
        ->and(config('support-tickets.listeners.'.InboundMessageReceived::class))->toContain(
            VectorizeLifecycleMessage::class,
        )
        ->and(config('support-tickets.listeners.'.OutboundMessageSent::class))->toBe([
            VectorizeLifecycleMessage::class,
        ]);
});

it('binds the configured ticket reply signature resolver', function () {
    config()->set('support-tickets.replies.signature_resolver', DeterministicTicketReplySignatureResolver::class);
    app()->forgetInstance(ResolvesTicketReplySignature::class);

    (new SupportTicketsServiceProvider(app()))->register();

    expect(app(ResolvesTicketReplySignature::class))->toBeInstanceOf(DeterministicTicketReplySignatureResolver::class);
});

it('registers configured package lifecycle listeners', function () {
    Event::fake();

    config()->set('support-tickets.listeners', [
        InboundMessageReceived::class => [
            PackageLifecycleListener::class,
        ],
    ]);

    (new SupportTicketsServiceProvider(app()))->boot();

    Event::assertListening(InboundMessageReceived::class, PackageLifecycleListener::class);
});

it('registers default package lifecycle listeners from configuration', function () {
    Event::fake();

    (new SupportTicketsServiceProvider(app()))->boot();

    Event::assertListening(InboundMessageReceived::class, VectorizeLifecycleMessage::class);
    Event::assertListening(OutboundMessageSent::class, VectorizeLifecycleMessage::class);
});

it('loads package reply translations', function () {
    app()->setLocale('en');

    expect(trans('support-tickets::replies.quoted_parent_attribution', [
        'date' => '09/05/2026 10.00',
        'sender' => 'Jane',
    ]))->toBe('On 09/05/2026 10.00, Jane wrote:');

    app()->setLocale('da');

    expect(trans('support-tickets::replies.quoted_parent_attribution', [
        'date' => '09/05/2026 10.00',
        'sender' => 'Jane',
    ]))->toBe('Den 09/05/2026 10.00 skrev Jane:');
});
