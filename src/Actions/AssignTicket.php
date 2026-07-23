<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Model;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class AssignTicket
{
    public function handle(Ticket $ticket, ?Model $assignee, ?Model $actor = null): Ticket
    {
        $previous = [
            'type' => $ticket->assignee_type,
            'id' => $ticket->assignee_id,
        ];

        $ticket->forceFill([
            'assignee_type' => $assignee?->getMorphClass(),
            'assignee_id' => $assignee?->getKey(),
        ])->save();

        $ticket->recordEvent(TicketEventType::Assigned, [
            'previous' => $previous,
            'assignee_type' => $ticket->assignee_type,
            'assignee_id' => $ticket->assignee_id,
        ], $actor);

        return $ticket->refresh();
    }
}
