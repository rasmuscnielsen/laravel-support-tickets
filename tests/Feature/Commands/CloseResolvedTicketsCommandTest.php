<?php

use Carbon\Carbon;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('closes resolved tickets older than the configured age', function () {
    $this->travelTo(Carbon::parse('2026-05-15 12:00:00', 'UTC'));

    config()->set('support-tickets.auto_close_resolved_tickets.enabled', true);
    config()->set('support-tickets.auto_close_resolved_tickets.after_days', 7);

    $inbox = SupportTickets::inbox();
    $resolvedAt = now('UTC')->subDays(8);
    $ticket = SupportTickets::ticket($inbox, [
        'status' => TicketStatus::Resolved,
        'resolved_at' => $resolvedAt,
    ]);

    $this->artisan('support-tickets:tickets:close-resolved')->assertSuccessful();

    $ticket->refresh();
    $event = $ticket->events()->sole();

    expect($ticket->status)->toBe(TicketStatus::Closed)
        ->and($ticket->resolved_at->toDateTimeString())->toBe($resolvedAt->toDateTimeString())
        ->and($ticket->closed_at->toDateTimeString())->toBe(now('UTC')->toDateTimeString())
        ->and($event->type)->toBe(TicketEventType::StatusChanged)
        ->and($event->actor_type)->toBeNull()
        ->and($event->actor_id)->toBeNull()
        ->and($event->properties)->toEqual([
            'from' => TicketStatus::Resolved->value,
            'to' => TicketStatus::Closed->value,
        ]);
});

it('ignores tickets that are not stale resolved tickets', function () {
    $this->travelTo(Carbon::parse('2026-05-15 12:00:00', 'UTC'));

    config()->set('support-tickets.auto_close_resolved_tickets.enabled', true);
    config()->set('support-tickets.auto_close_resolved_tickets.after_days', 7);

    $inbox = SupportTickets::inbox();
    $oldResolvedAt = now('UTC')->subDays(8);
    $recentResolvedAt = now('UTC')->subDays(6)->addMinute();

    $tickets = collect([
        SupportTickets::ticket($inbox, ['status' => TicketStatus::Resolved]),
        SupportTickets::ticket($inbox, ['status' => TicketStatus::Resolved, 'resolved_at' => $recentResolvedAt]),
        SupportTickets::ticket($inbox, ['status' => TicketStatus::New, 'resolved_at' => $oldResolvedAt]),
        SupportTickets::ticket($inbox, ['status' => TicketStatus::Open, 'resolved_at' => $oldResolvedAt]),
        SupportTickets::ticket($inbox, ['status' => TicketStatus::Closed, 'resolved_at' => $oldResolvedAt, 'closed_at' => now('UTC')->subDays(2)]),
        SupportTickets::ticket($inbox, ['status' => TicketStatus::Spam, 'resolved_at' => $oldResolvedAt, 'closed_at' => now('UTC')->subDays(2)]),
    ]);

    $this->artisan('support-tickets:tickets:close-resolved')->assertSuccessful();

    expect($tickets->map(fn ($ticket): TicketStatus => $ticket->fresh()->status)->all())->toBe([
        TicketStatus::Resolved,
        TicketStatus::Resolved,
        TicketStatus::New,
        TicketStatus::Open,
        TicketStatus::Closed,
        TicketStatus::Spam,
    ])->and($tickets->sum(fn ($ticket): int => $ticket->events()->count()))->toBe(0);
});

it('does not close stale resolved tickets when auto-close is disabled', function () {
    $this->travelTo(Carbon::parse('2026-05-15 12:00:00', 'UTC'));

    config()->set('support-tickets.auto_close_resolved_tickets.enabled', false);
    config()->set('support-tickets.auto_close_resolved_tickets.after_days', 7);

    $ticket = SupportTickets::ticket(SupportTickets::inbox(), [
        'status' => TicketStatus::Resolved,
        'resolved_at' => now('UTC')->subDays(8),
    ]);

    $this->artisan('support-tickets:tickets:close-resolved')->assertSuccessful();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Resolved)
        ->and($ticket->events()->count())->toBe(0);
});
