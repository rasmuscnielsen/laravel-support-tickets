<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Model;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketPriority;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class ChangeTicketPriority
{
    public function handle(Ticket $ticket, TicketPriority $priority, ?Model $actor = null): Ticket
    {
        $previous = $ticket->priority;

        $ticket->forceFill(['priority' => $priority])->save();

        $ticket->recordEvent(TicketEventType::PriorityChanged, [
            'from' => $previous?->value,
            'to' => $priority->value,
        ], $actor);

        return $ticket->refresh();
    }
}
