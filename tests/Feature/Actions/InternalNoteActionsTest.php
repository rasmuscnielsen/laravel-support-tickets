<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\CreateInternalNote;
use Rasmuscnielsen\LaravelSupportTickets\Actions\DeleteInternalNote;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UpdateInternalNote;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\MessageContent;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('creates updates and deletes internal notes with audit events', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $actor = SupportTickets::ticket($inbox, ['subject' => 'Actor']);
    Ticket::withoutTimestamps(fn () => $ticket->forceFill(['updated_at' => now()->subMinute()])->save());
    $activityBefore = $ticket->updated_at->copy();

    $note = app(CreateInternalNote::class)->handle($ticket, 'Check refund before replying.', $actor);

    expect($note->direction)->toBe(MessageDirection::Internal)
        ->and($note->type)->toBe(MessageType::Note)
        ->and($note->parse_status)->toBe(MessageParseStatus::Parsed)
        ->and($note->inbox_id)->toBe($inbox->id)
        ->and($note->ticket_id)->toBe($ticket->id)
        ->and($note->content->text)->toBe('Check refund before replying.')
        ->and($note->content->full_text)->toBe('Check refund before replying.')
        ->and($ticket->fresh()->updated_at->greaterThan($activityBefore))->toBeTrue();

    $created = $ticket->events()->where('type', TicketEventType::InternalNoteCreated)->firstOrFail();

    expect($created->actor->is($actor))->toBeTrue()
        ->and($created->message_id)->toBe($note->id)
        ->and($created->properties)->toMatchArray([
            'note_id' => $note->id,
            'body_preview' => 'Check refund before replying.',
        ]);

    $ticket = $ticket->fresh();
    Ticket::withoutTimestamps(fn () => $ticket->forceFill(['updated_at' => now()->subMinute()])->save());
    $activityBefore = $ticket->updated_at->copy();
    $updated = app(UpdateInternalNote::class)->handle($note, 'Refund checked. Reply can be sent.', $actor);

    expect($updated->content->text)->toBe('Refund checked. Reply can be sent.')
        ->and($updated->content->full_text)->toBe('Refund checked. Reply can be sent.')
        ->and($ticket->fresh()->updated_at->greaterThan($activityBefore))->toBeTrue();

    app(UpdateInternalNote::class)->handle($updated, 'Refund checked. Reply can be sent.', $actor);

    $updatedEvent = $ticket->events()->where('type', TicketEventType::InternalNoteUpdated)->firstOrFail();

    expect($ticket->events()->where('type', TicketEventType::InternalNoteUpdated)->count())->toBe(1)
        ->and($updatedEvent->actor->is($actor))->toBeTrue()
        ->and($updatedEvent->message_id)->toBe($note->id)
        ->and($updatedEvent->properties)->toMatchArray([
            'note_id' => $note->id,
            'previous_preview' => 'Check refund before replying.',
            'body_preview' => 'Refund checked. Reply can be sent.',
        ]);

    $ticket = $ticket->fresh();
    Ticket::withoutTimestamps(fn () => $ticket->forceFill(['updated_at' => now()->subMinute()])->save());
    $activityBefore = $ticket->updated_at->copy();
    app(DeleteInternalNote::class)->handle($updated, $actor);

    $this->assertModelMissing($updated);
    expect(Message::query()->whereKey($note->id)->exists())->toBeFalse()
        ->and(MessageContent::query()->where('message_id', $note->id)->exists())->toBeFalse()
        ->and($ticket->fresh()->updated_at->greaterThan($activityBefore))->toBeTrue();

    $deletedEvent = $ticket->events()->where('type', TicketEventType::InternalNoteDeleted)->firstOrFail();

    expect($deletedEvent->actor->is($actor))->toBeTrue()
        ->and($deletedEvent->message_id)->toBeNull()
        ->and($deletedEvent->properties)->toMatchArray([
            'note_id' => $note->id,
            'body_preview' => 'Refund checked. Reply can be sent.',
        ]);
});
