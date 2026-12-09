<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\CreateInternalNote;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UpsertTicketDraft;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Tests\Fixtures\DeterministicTicketReplySignatureResolver;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('creates drafts with stable reply headers and recipient defaults', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_message_id' => 'parent@example.com',
        'mail_references' => ['<root@example.com>'],
    ]);

    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null, [
        'created_by_type' => 'system',
    ]);

    expect($draft)->toBeInstanceOf(Message::class)
        ->and($draft->status)->toBe(MessageStatus::Draft)
        ->and($draft->subject)->toBe('Re: Where is my order?')
        ->and($draft->direction->value)->toBe('Outbound')
        ->and($draft->type->value)->toBe('Email')
        ->and($draft->inbox_id)->toBe($inbox->id)
        ->and($draft->parent_id)->toBe($parent->id)
        ->and($draft->mail_from)->toEqual([['address' => 'support@example.com', 'name' => 'Example Support']])
        ->and($draft->mail_to)->toEqual([['address' => 'jane@example.com', 'name' => 'Jane']])
        ->and($draft->mail_in_reply_to_message_id)->toBe('<parent@example.com>')
        ->and($draft->mail_references)->toEqual(['<root@example.com>', '<parent@example.com>'])
        ->and($draft->content->text)->toBe('Hello Jane');
});

it('stores draft body separately from generated signature and quote content', function () {
    SupportTickets::useSignatureResolver(DeterministicTicketReplySignatureResolver::class);

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'sent_at' => now()->setDate(2026, 5, 9)->setTime(10, 0),
    ]);
    $parent->content()->create([
        'text' => 'Original question',
        'html' => '<p>Original question</p>',
        'full_text' => 'Original question',
        'full_html' => '<!doctype html><html><body><p>Original question</p></body></html>',
    ]);

    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', '<p><strong>Hello Jane</strong></p>');

    expect($draft->content->text)->toBe('Hello Jane')
        ->and($draft->content->html)->toBe('<p><strong>Hello Jane</strong></p>')
        ->and($draft->content->signature_text)->toBe("Regards\nJohn")
        ->and($draft->content->quoted_text)
        ->toContain(', Jane wrote:')
        ->toContain('> Original question')
        ->and($draft->content->full_text)
        ->toContain("Hello Jane\n\nRegards\nJohn\n\nOn ")
        ->toContain('> Original question')
        ->and($draft->content->full_html)
        ->toStartWith('<html aria-label="message body">')
        ->toContain('<strong>Hello Jane</strong>')
        ->toContain('<strong>John</strong>')
        ->toContain('support-quoted-parent');
});

it('rejects internal notes as draft parents', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $note = app(CreateInternalNote::class)->handle($ticket, 'Private note');

    app(UpsertTicketDraft::class)->handle($ticket, $note, 'Hello Jane', null);
})->throws(InvalidArgumentException::class, 'Draft replies must be created from an email message on the ticket.');

it('creates first-message drafts without a parent message', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, [
        'subject' => 'Order question',
        'requester_email' => 'jane@example.com',
        'requester_name' => 'Jane',
    ]);

    $draft = app(UpsertTicketDraft::class)->handle($ticket, null, 'Hello Jane', null);

    expect($draft->status)->toBe(MessageStatus::Draft)
        ->and($draft->parent_id)->toBeNull()
        ->and($draft->subject)->toBe('Order question')
        ->and($draft->mail_from)->toEqual([['address' => 'support@example.com', 'name' => 'Example Support']])
        ->and($draft->mail_to)->toEqual([['address' => 'jane@example.com', 'name' => 'Jane']])
        ->and($draft->mail_references)->toEqual([]);
});

it('updates editable drafts through the domain upsert action', function () {
    SupportTickets::useSignatureResolver(DeterministicTicketReplySignatureResolver::class);

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $parent->content()->create([
        'text' => 'Original question',
        'full_text' => 'Original question',
        'full_html' => '<!doctype html><html><body><p>Original question</p></body></html>',
    ]);

    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Original reply', null);
    $draft->forceFill([
        'status' => MessageStatus::Scheduled,
        'scheduled_send_at' => now()->addHour(),
    ])->save();

    $updated = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Updated reply', '<p><strong>Updated reply</strong></p>', [], $draft);

    expect($updated->id)->toBe($draft->id)
        ->and($updated->status)->toBe(MessageStatus::Draft)
        ->and($updated->scheduled_send_at)->toBeNull()
        ->and($updated->content->text)->toBe('Updated reply')
        ->and($updated->content->html)->toBe('<p><strong>Updated reply</strong></p>')
        ->and($updated->content->signature_text)->toBe("Regards\nJohn")
        ->and($updated->content->quoted_text)->toContain('> Original question')
        ->and($updated->content->full_text)->toContain("Updated reply\n\nRegards\nJohn")
        ->and($updated->content->full_html)->toContain('<strong>Updated reply</strong>');
});

it('refreshes draft sender from the inbox profile when updating drafts', function () {
    $inbox = SupportTickets::inbox(['profile' => 'draft-sender-refresh']);
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);

    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Original reply', null);
    $savedDraftSender = $draft->mail_from;

    config()->set('support-tickets.profiles.draft-sender-refresh.sender', [
        'address' => 'updated-support@example.com',
        'name' => 'Updated Support',
    ]);

    $updated = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Updated reply', null, [], $draft);

    expect($savedDraftSender)->toEqual([['address' => 'support@example.com', 'name' => 'Example Support']])
        ->and($updated->mail_from)->toEqual([['address' => 'updated-support@example.com', 'name' => 'Updated Support']]);
});

it('updates the draft instance it was given', function () {
    $ticket = SupportTickets::ticket(SupportTickets::inbox());
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'First', null);
    Message::query()->whereKey($draft->id)->update(['status' => MessageStatus::Scheduled->value]);

    $updated = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Second', null, draft: $draft);

    expect($updated)->toBe($draft)
        ->and($draft->status)->toBe(MessageStatus::Draft)
        ->and($draft->content->text)->toBe('Second');
});
