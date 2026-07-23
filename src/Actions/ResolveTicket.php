<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Model;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class ResolveTicket
{
    public function __construct(
        protected ChangeTicketStatus $changeTicketStatus,
    ) {}

    public function handle(Ticket $ticket, ?Model $actor = null): Ticket
    {
        return $this->changeTicketStatus->handle($ticket, TicketStatus::Resolved, $actor);
    }
}
