<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\AssignTicket;
use Rasmuscnielsen\LaravelSupportTickets\Actions\ChangeTicketPriority;
use Rasmuscnielsen\LaravelSupportTickets\Actions\ChangeTicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Actions\CloseTicket;
use Rasmuscnielsen\LaravelSupportTickets\Actions\MarkTicketAsSpam;
use Rasmuscnielsen\LaravelSupportTickets\Actions\ReopenTicket;
use Rasmuscnielsen\LaravelSupportTickets\Actions\ResolveTicket;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UnassignTicket;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketPriority;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('assigns and unassigns tickets with audit events', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $actor = SupportTickets::ticket($inbox, ['subject' => 'Actor']);
    $assignee = SupportTickets::ticket($inbox, ['subject' => 'Assignee']);

    app(AssignTicket::class)->handle($ticket, $assignee, $actor);
    app(UnassignTicket::class)->handle($ticket->fresh(), $actor);

    $events = $ticket->events()->where('type', TicketEventType::Assigned)->oldest('id')->get();

    expect($ticket->fresh()->assignee)->toBeNull()
        ->and($events)->toHaveCount(2)
        ->and($events[0]->actor->is($actor))->toBeTrue()
        ->and($events[0]->properties)->toMatchArray([
            'previous' => ['type' => null, 'id' => null],
            'assignee_type' => $assignee->getMorphClass(),
            'assignee_id' => $assignee->id,
        ])
        ->and($events[1]->properties)->toMatchArray([
            'previous' => ['type' => $assignee->getMorphClass(), 'id' => $assignee->id],
            'assignee_type' => null,
            'assignee_id' => null,
        ]);
});

it('changes ticket priority with an audit event', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $actor = SupportTickets::ticket($inbox, ['subject' => 'Actor']);

    app(ChangeTicketPriority::class)->handle($ticket, TicketPriority::High, $actor);

    $event = $ticket->events()->where('type', TicketEventType::PriorityChanged)->firstOrFail();

    expect($ticket->fresh()->priority)->toBe(TicketPriority::High)
        ->and($event->actor->is($actor))->toBeTrue()
        ->and($event->properties)->toEqual([
            'from' => TicketPriority::Normal->value,
            'to' => TicketPriority::High->value,
        ]);
});

it('does not persist package level needs response state on tickets', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);

    expect($ticket->fresh()->getAttributes())->not->toHaveKey('needs_response');
});

it('changes ticket statuses with the expected lifecycle timestamps', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $actor = SupportTickets::ticket($inbox, ['subject' => 'Actor']);

    $resolved = app(ResolveTicket::class)->handle($ticket, $actor);

    expect($resolved->status)->toBe(TicketStatus::Resolved)
        ->and($resolved->resolved_at)->not->toBeNull()
        ->and($resolved->closed_at)->toBeNull();

    $reopened = app(ReopenTicket::class)->handle($resolved, $actor);

    expect($reopened->status)->toBe(TicketStatus::Open)
        ->and($reopened->resolved_at)->toBeNull()
        ->and($reopened->closed_at)->toBeNull();

    $closed = app(CloseTicket::class)->handle($reopened, $actor);

    expect($closed->status)->toBe(TicketStatus::Closed)
        ->and($closed->resolved_at)->not->toBeNull()
        ->and($closed->closed_at)->not->toBeNull();

    $new = app(ChangeTicketStatus::class)->handle($closed, TicketStatus::New, $actor);

    expect($new->status)->toBe(TicketStatus::New)
        ->and($new->resolved_at)->toBeNull()
        ->and($new->closed_at)->toBeNull();

    $spam = app(MarkTicketAsSpam::class)->handle($new, $actor);

    expect($spam->status)->toBe(TicketStatus::Spam)
        ->and($spam->resolved_at)->toBeNull()
        ->and($spam->closed_at)->not->toBeNull();

    $resolvedAgain = app(ResolveTicket::class)->handle($spam, $actor);
    $events = $ticket->events()->where('type', TicketEventType::StatusChanged)->oldest('id')->get();

    expect($resolvedAgain->status)->toBe(TicketStatus::Resolved)
        ->and($resolvedAgain->closed_at)->toBeNull()
        ->and($events)->toHaveCount(6)
        ->and($events->pluck('properties.to')->all())->toBe([
            TicketStatus::Resolved->value,
            TicketStatus::Open->value,
            TicketStatus::Closed->value,
            TicketStatus::New->value,
            TicketStatus::Spam->value,
            TicketStatus::Resolved->value,
        ])
        ->and($events->every(fn ($event): bool => $event->actor->is($actor)))->toBeTrue();
});
