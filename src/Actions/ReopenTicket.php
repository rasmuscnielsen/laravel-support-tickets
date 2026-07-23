<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Model;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class ReopenTicket
{
    public function __construct(
        protected ChangeTicketStatus $changeTicketStatus,
    ) {}

    public function handle(Ticket $ticket, ?Model $actor = null): Ticket
    {
        return $this->changeTicketStatus->handle($ticket, TicketStatus::Open, $actor);
    }
}
