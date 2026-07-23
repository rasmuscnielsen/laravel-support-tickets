<?php

use Illuminate\Support\Facades\Queue;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UpsertTicketDraft;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Jobs\SendDraft;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('queues due scheduled drafts', function () {
    Queue::fake();

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $dueDraft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Due answer', null);
    $futureDraft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Future answer', null);

    $dueDraft->forceFill([
        'status' => MessageStatus::Scheduled,
        'scheduled_send_at' => now()->subMinute(),
    ])->save();

    $futureDraft->forceFill([
        'status' => MessageStatus::Scheduled,
        'scheduled_send_at' => now()->addHour(),
    ])->save();

    $this->artisan('support-tickets:drafts:send-scheduled')->assertSuccessful();

    Queue::assertPushed(SendDraft::class, fn (SendDraft $job): bool => $job->draft->is($dueDraft));
    Queue::assertPushed(SendDraft::class, 1);

    expect($dueDraft->fresh()->status)->toBe(MessageStatus::Queued)
        ->and($futureDraft->fresh()->status)->toBe(MessageStatus::Scheduled);
});

it('does not queue stale scheduled drafts after a newer inbound customer message', function () {
    Queue::fake();

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, ['received_at' => now()->subMinutes(10)]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Due answer', null);

    $draft->forceFill([
        'status' => MessageStatus::Scheduled,
        'scheduled_send_at' => now()->subMinute(),
        'updated_at' => now()->subMinutes(5),
    ])->save();

    SupportTickets::message($ticket, [
        'mail_message_id' => '<newer@example.com>',
        'received_at' => now()->subMinute(),
    ]);

    $this->artisan('support-tickets:drafts:send-scheduled')->assertSuccessful();

    Queue::assertNothingPushed();

    expect($draft->fresh()->status)->toBe(MessageStatus::Scheduled);
});
