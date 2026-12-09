<?php

use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Attachment;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Rasmuscnielsen\LaravelSupportTickets\Models\Inbox;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\MessageContent;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;
use Rasmuscnielsen\LaravelSupportTickets\Models\TicketEvent;
use Tests\Fixtures\AppMessageType;
use Tests\Fixtures\AppTicketEventType;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('offers a clean model api for tickets, messages, events, and embeddings', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<inbound@example.com>',
    ]);
    $content = $message->content()->create([
        'text' => "Hello\n\nWhere is my order?\n\nJane",
        'signature_text' => 'Jane',
        'full_text' => "Hello\n\nWhere is my order?\n\nJane",
        'parser_version' => 'stub',
    ]);

    $ticket->requester()->associate($inbox);
    $ticket->context()->associate($message);
    $ticket->save();

    $draft = $ticket->messages()->create([
        'inbox_id' => $inbox->id,
        'parent_id' => $message->id,
        'direction' => MessageDirection::Outbound,
        'status' => MessageStatus::Draft,
        'subject' => 'Re: Where is my order?',
        'mail_to' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'created_by_type' => 'system',
    ]);
    $draft->content()->create([
        'text' => 'Hello Jane',
    ]);
    $draft->attachments()->create([
        'storage_path' => 'support-attachments/drafts/guide.pdf',
        'filename' => 'guide.pdf',
        'mime_type' => 'application/pdf',
        'is_inline' => false,
    ]);

    $event = $ticket->recordEvent(TicketEventType::MessageReceived, [
        'message_id' => $message->id,
        'actor_type' => $ticket->getMorphClass(),
        'actor_id' => $ticket->id,
        'preview' => 'Hello',
    ]);

    $embedding = $ticket->embeddings()->create([
        'ticket_id' => $ticket->id,
        'chunk_type' => EmbeddingChunkType::TicketConversation,
        'content_hash' => hash('sha256', $content->text),
        'embedding_model' => 'text-embedding-3-small',
    ]);

    expect($inbox->tickets()->first())->toBeInstanceOf(Ticket::class)
        ->and($ticket->inbox)->toBeInstanceOf(Inbox::class)
        ->and($ticket->messages()->first())->toBeInstanceOf(Message::class)
        ->and($message->content)->toBeInstanceOf(MessageContent::class)
        ->and($message->attachments()->getModel())->toBeInstanceOf(Attachment::class)
        ->and($ticket->drafts()->first())->toBeInstanceOf(Message::class)
        ->and($draft->isDraft())->toBeTrue()
        ->and($message->isDelivered())->toBeTrue()
        ->and($draft->parent)->toBeInstanceOf(Message::class)
        ->and($draft->attachments()->getModel())->toBeInstanceOf(Attachment::class)
        ->and($event)->toBeInstanceOf(TicketEvent::class)
        ->and($event->message->is($message))->toBeTrue()
        ->and($event->actor->is($ticket))->toBeTrue()
        ->and($event->properties)->toEqual(['preview' => 'Hello'])
        ->and($ticket->fresh()->requester->is($inbox))->toBeTrue()
        ->and($ticket->fresh()->context->is($message))->toBeTrue()
        ->and($embedding)->toBeInstanceOf(Embedding::class)
        ->and($embedding->ticket->is($ticket))->toBeTrue()
        ->and($embedding->message)->toBeNull()
        ->and($ticket->fresh()->status)->toBe(TicketStatus::Open)
        ->and($message->fresh()->direction)->toBe(MessageDirection::Inbound);
});

it('casts message types to the configured application enum', function () {
    config()->set('support-tickets.enums.message_type', AppMessageType::class);

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);

    $email = SupportTickets::message($ticket);
    $custom = SupportTickets::message($ticket, [
        'mail_message_id' => '<custom-type@example.com>',
        'type' => AppMessageType::WhatsApp,
    ]);

    expect($email->fresh()->type)->toBe(AppMessageType::Email)
        ->and($email->fresh()->isEmail())->toBeTrue()
        ->and($custom->fresh()->type)->toBe(AppMessageType::WhatsApp)
        ->and($custom->fresh()->isEmail())->toBeFalse()
        ->and(Message::query()->where('type', AppMessageType::WhatsApp->value)->count())->toBe(1);
});

it('accepts package enum cases on models configured with a custom message type enum', function () {
    config()->set('support-tickets.enums.message_type', AppMessageType::class);

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket);

    $message->type = MessageType::Note;
    $message->save();

    expect($message->fresh()->type)->toBe(AppMessageType::Note);
});

it('rejects message types missing from the configured enum', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);

    SupportTickets::message($ticket, [
        'mail_message_id' => '<invalid-type@example.com>',
        'type' => 'WhatsApp',
    ]);
})->throws(ValueError::class);

it('records and casts ticket events with the configured application enum', function () {
    config()->set('support-tickets.enums.ticket_event_type', AppTicketEventType::class);

    $ticket = SupportTickets::ticket(SupportTickets::inbox());
    $ticket->recordEvent(AppTicketEventType::Escalated, ['to' => 'tier 2']);
    $ticket->recordEvent(TicketEventType::PriorityChanged);

    expect($ticket->events()->oldest('id')->pluck('type')->all())
        ->toBe([AppTicketEventType::Escalated, AppTicketEventType::PriorityChanged])
        ->and($ticket->events()->oldest('id')->first()->toArray()['type'])->toBe('Escalated');
});
