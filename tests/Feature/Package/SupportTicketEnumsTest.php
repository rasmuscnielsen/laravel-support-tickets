<?php

use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketPriority;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;

it('stores support enum values as pascal case strings', function () {
    expect(TicketStatus::New->value)->toBe('New')
        ->and(TicketStatus::Open->value)->toBe('Open')
        ->and(TicketStatus::Resolved->value)->toBe('Resolved')
        ->and(TicketStatus::Closed->value)->toBe('Closed')
        ->and(TicketStatus::Spam->value)->toBe('Spam')
        ->and(TicketPriority::Normal->value)->toBe('Normal')
        ->and(MessageDirection::Inbound->value)->toBe('Inbound')
        ->and(MessageType::Email->value)->toBe('Email')
        ->and(MessageType::Note->value)->toBe('Note')
        ->and(MessageParseStatus::Pending->value)->toBe('Pending')
        ->and(MessageStatus::Draft->value)->toBe('Draft')
        ->and(MessageStatus::FailedSending->value)->toBe('FailedSending')
        ->and(EmbeddingChunkType::TicketConversation->value)->toBe('TicketConversation')
        ->and(TicketEventType::MessageReceived->value)->toBe('MessageReceived')
        ->and(TicketEventType::TriageCompleted->value)->toBe('TriageCompleted')
        ->and(TicketEventType::DraftGenerationRequested->value)->toBe('DraftGenerationRequested')
        ->and(TicketEventType::InternalNoteCreated->value)->toBe('InternalNoteCreated');
});
