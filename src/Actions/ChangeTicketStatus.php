<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class ChangeTicketStatus
{
    public function handle(Ticket $ticket, TicketStatus $status, ?Model $actor = null): Ticket
    {
        $previous = $ticket->status;

        $ticket->forceFill([
            'status' => $status,
            'resolved_at' => $this->resolvedAt($ticket, $status),
            'closed_at' => $this->closedAt($ticket, $status),
        ])->save();

        $ticket->recordEvent(TicketEventType::StatusChanged, [
            'from' => $previous?->value,
            'to' => $status->value,
        ], $actor);

        return $ticket->refresh();
    }

    protected function resolvedAt(Ticket $ticket, TicketStatus $status): ?CarbonInterface
    {
        return match ($status) {
            TicketStatus::Resolved, TicketStatus::Closed => $ticket->resolved_at ?? now(),
            TicketStatus::New, TicketStatus::Open => null,
            default => $ticket->resolved_at,
        };
    }

    protected function closedAt(Ticket $ticket, TicketStatus $status): ?CarbonInterface
    {
        return match ($status) {
            TicketStatus::Closed, TicketStatus::Spam => $ticket->closed_at ?? now(),
            TicketStatus::New, TicketStatus::Open, TicketStatus::Resolved => null,
            default => $ticket->closed_at,
        };
    }
}
