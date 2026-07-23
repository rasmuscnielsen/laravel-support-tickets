<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\UpsertTicketDraft;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Jobs\SendDraft;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Workflows\SendDraftReply;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('delegates the package send job to the outbound workflow', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<package-message@example.com>',
    ]);
    $message->content()->create([
        'text' => 'Where is my order?',
        'full_text' => 'Where is my order?',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $message, 'Hello Jane', null, [
        'created_by_type' => 'system',
    ]);
    $draft->forceFill(['status' => MessageStatus::Queued])->save();
    $sendDraftReply = Mockery::mock(SendDraftReply::class);
    $sendDraftReply
        ->expects('handle')
        ->withArgs(fn (Message $jobDraft): bool => $jobDraft->is($draft))
        ->andReturn($message);

    (new SendDraft($draft))->handle($sendDraftReply);
});

it('does not send drafts that are no longer queued', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<package-message@example.com>',
    ]);
    $message->content()->create([
        'text' => 'Where is my order?',
        'full_text' => 'Where is my order?',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $message, 'Hello Jane', null, [
        'created_by_type' => 'system',
    ]);
    $sendDraftReply = Mockery::mock(SendDraftReply::class);
    $sendDraftReply->shouldNotReceive('handle');

    (new SendDraft($draft))->handle($sendDraftReply);
});
