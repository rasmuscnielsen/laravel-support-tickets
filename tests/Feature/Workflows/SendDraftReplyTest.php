<?php

use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UpsertTicketDraft;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Events\OutboundMessageSent;
use Rasmuscnielsen\LaravelSupportTickets\Mail\TicketReplyMail;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Workflows\SendDraftReply;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('sends a draft through mail and records an outbound support message', function () {
    Mail::fake();

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, ['status' => TicketStatus::New]);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);
    $attachment = $draft->attachments()->create([
        'storage_disk' => 'local',
        'storage_path' => 'support-attachments/drafts/guide.pdf',
        'filename' => 'guide.pdf',
        'mime_type' => 'application/pdf',
        'is_inline' => false,
    ]);

    Event::fake([OutboundMessageSent::class]);

    $message = app(SendDraftReply::class)->handle($draft);

    Mail::assertSent(
        TicketReplyMail::class,
        fn (TicketReplyMail $mail): bool => $mail->hasAttachment(
            Attachment::fromStorageDisk('local', 'support-attachments/drafts/guide.pdf')
                ->as('guide.pdf')
                ->withMime('application/pdf')
        )
            && $mail->envelope()->from->name === 'Example Support'
            && $mail->envelope()->from->address === 'support@example.com'
    );

    expect($message->direction)->toBe(MessageDirection::Outbound)
        ->and($message->mail_message_id)->not->toBeNull()
        ->and($message->mail_from)->toEqual([['address' => 'support@example.com', 'name' => 'Example Support']])
        ->and($message->content->text)->toBe('Hello Jane')
        ->and($message->content->full_text)->toBe('Hello Jane')
        ->and($message->content->html)->toBeNull()
        ->and($message->content->full_html)->toStartWith('<html aria-label="message body">')
        ->and($message->content->full_html)->toContain('Hello Jane')
        ->and($draft->fresh()->status)->toBe(MessageStatus::Sent)
        ->and($attachment->fresh()->message_id)->toBe($message->id)
        ->and($message->attachments()->count())->toBe(1)
        ->and($ticket->fresh()->status)->toBe(TicketStatus::New)
        ->and($ticket->events()->where('type', TicketEventType::MessageSent)->exists())->toBeTrue();

    Event::assertDispatched(
        OutboundMessageSent::class,
        fn (OutboundMessageSent $event): bool => $event->message->is($message)
            && $event->draft->is($draft)
            && $event->draft->status === MessageStatus::Sent
            && $event->message->ticket->events()
                ->where('type', TicketEventType::MessageSent)
                ->where('message_id', $message->id)
                ->exists()
    );
});

it('uses saved full draft content for mail while preserving actual message content', function () {
    Mail::fake();
    Event::fake([OutboundMessageSent::class]);

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Actual answer', '<p>Actual answer</p>');
    $draft->content()->update([
        'text' => 'Actual answer',
        'html' => '<p>Actual answer</p>',
        'full_text' => "Actual answer\n\nSaved signature",
        'full_html' => '<p>Actual answer</p><p>Saved signature</p>',
    ]);

    $message = app(SendDraftReply::class)->handle($draft->refresh());

    Mail::assertSent(
        TicketReplyMail::class,
        fn (TicketReplyMail $mail): bool => $mail->textBody === "Actual answer\n\nSaved signature"
            && $mail->htmlBody === '<p>Actual answer</p><p>Saved signature</p>'
    );

    expect($message->content->text)->toBe('Actual answer')
        ->and($message->content->html)->toBe('<p>Actual answer</p>')
        ->and($message->content->full_text)->toBe("Actual answer\n\nSaved signature")
        ->and($message->content->full_html)->toBe('<p>Actual answer</p><p>Saved signature</p>');
});

it('overwrites the saved draft sender from the current inbox profile when sending', function () {
    Mail::fake();
    Event::fake([OutboundMessageSent::class]);

    $inbox = SupportTickets::inbox(['profile' => 'send-sender-refresh']);
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);
    $savedDraftSender = $draft->mail_from;

    config()->set('support-tickets.profiles.send-sender-refresh.sender', [
        'address' => 'fresh-support@example.com',
        'name' => 'Fresh Support',
    ]);

    $message = app(SendDraftReply::class)->handle($draft);

    Mail::assertSent(
        TicketReplyMail::class,
        fn (TicketReplyMail $mail): bool => $mail->envelope()->from->address === 'fresh-support@example.com'
            && $mail->envelope()->from->name === 'Fresh Support'
    );

    expect($savedDraftSender)->toEqual([['address' => 'support@example.com', 'name' => 'Example Support']])
        ->and($message->mail_from)->toEqual([['address' => 'fresh-support@example.com', 'name' => 'Fresh Support']]);
});

it('fails hard before sending when a draft has no saved full body', function () {
    Mail::fake();

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);
    $draft->content()->update([
        'full_text' => null,
        'full_html' => null,
    ]);

    try {
        app(SendDraftReply::class)->handle($draft->refresh());
    } catch (LogicException $exception) {
        Mail::assertNothingSent();

        throw $exception;
    }
})->throws(LogicException::class, 'Draft reply cannot be sent without saved full_text or full_html content.');

it('does not create the outbound support message when sending mail fails', function () {
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp down'));

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    try {
        app(SendDraftReply::class)->handle($draft);
    } catch (RuntimeException $exception) {
        expect(Message::query()->where('direction', MessageDirection::Outbound)->count())->toBe(1)
            ->and($draft->fresh()->status)->toBe(MessageStatus::FailedSending)
            ->and($draft->fresh()->mail_message_id)->not->toBeNull();

        throw $exception;
    }
})->throws(RuntimeException::class, 'smtp down');

it('reuses the stable draft message id on send retries', function () {
    Mail::fake();

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);
    $attachment = $draft->attachments()->create([
        'storage_disk' => 'local',
        'storage_path' => 'support-attachments/drafts/retry.pdf',
        'filename' => 'retry.pdf',
        'mime_type' => 'application/pdf',
        'is_inline' => false,
    ]);

    Event::fake([OutboundMessageSent::class]);

    $first = app(SendDraftReply::class)->handle($draft);
    $second = app(SendDraftReply::class)->handle($draft->fresh());

    Mail::assertSent(TicketReplyMail::class, 1);

    expect($second->id)->toBe($first->id)
        ->and($draft->fresh()->mail_message_id)->toBe($first->mail_message_id)
        ->and(Message::query()->where('mail_message_id', $first->mail_message_id)->count())->toBe(1)
        ->and($attachment->fresh()->message_id)->toBe($first->id)
        ->and($first->attachments()->count())->toBe(1)
        ->and($draft->fresh()->attachments()->count())->toBe(1)
        ->and($ticket->events()->where('type', TicketEventType::MessageSent)->count())->toBe(1);

    Event::assertDispatched(OutboundMessageSent::class, 1);
});

it('does not resend an already sent draft', function () {
    Mail::fake();
    Event::fake([OutboundMessageSent::class]);

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);
    $message = app(SendDraftReply::class)->handle($draft);
    $draft->forceFill([
        'status' => MessageStatus::Sent,
        'mail_message_id' => $message->mail_message_id,
    ])->save();
    $attachment = $draft->attachments()->create([
        'storage_disk' => 'local',
        'storage_path' => 'support-attachments/drafts/recovered.pdf',
        'filename' => 'recovered.pdf',
        'mime_type' => 'application/pdf',
        'is_inline' => false,
    ]);

    Mail::fake();
    Event::fake([OutboundMessageSent::class]);

    $recovered = app(SendDraftReply::class)->handle($draft);

    Mail::assertNothingSent();

    expect($recovered->is($message))->toBeTrue()
        ->and($draft->fresh()->status)->toBe(MessageStatus::Sent)
        ->and($attachment->fresh()->message_id)->toBe($message->id)
        ->and($message->attachments()->count())->toBe(1)
        ->and($ticket->events()->where('type', TicketEventType::MessageSent)->count())->toBe(1);

    Event::assertNotDispatched(OutboundMessageSent::class);
});

it('threads consecutive team replies through the previous outbound message', function () {
    Mail::fake();
    Event::fake([OutboundMessageSent::class]);

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_message_id' => '<customer@example.com>',
    ]);

    $firstDraft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'First answer', null);
    $firstReply = app(SendDraftReply::class)->handle($firstDraft);

    $secondDraft = app(UpsertTicketDraft::class)->handle($ticket, $firstReply, 'Second answer', null, [
        'mail_to' => $parent->mail_from,
    ]);
    $secondReply = app(SendDraftReply::class)->handle($secondDraft);

    expect($secondReply->parent_id)->toBe($firstReply->id)
        ->and($secondReply->mail_in_reply_to_message_id)->toBe($firstReply->mail_message_id)
        ->and($secondReply->mail_references)->toEqual([
            '<customer@example.com>',
            $firstReply->mail_message_id,
        ])
        ->and($secondReply->content->text)->toBe('Second answer')
        ->and($secondReply->content->text)->not->toContain('First answer')
        ->and($secondReply->content->html)->toBeNull()
        ->and($secondReply->content->full_text)->toContain('Second answer')
        ->and($secondReply->content->full_text)->toContain('> First answer')
        ->and($secondReply->content->full_html)->toContain('support-quoted-parent')
        ->and($secondReply->content->full_html)->toContain('First answer');
});

it('leaves a failed send unmarked for retry when retrying is disabled', function () {
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp down'));

    $ticket = SupportTickets::ticket(SupportTickets::inbox());
    $draft = app(UpsertTicketDraft::class)->handle($ticket, SupportTickets::message($ticket), 'Hello Jane', null);

    expect(fn () => app(SendDraftReply::class)->handle($draft, retryOnFailure: false))->toThrow(RuntimeException::class, 'smtp down')
        ->and($draft->fresh()->status)->toBe(MessageStatus::Sending);
});
