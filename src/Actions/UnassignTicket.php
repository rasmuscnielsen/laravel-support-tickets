<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Model;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class UnassignTicket
{
    public function __construct(
        protected AssignTicket $assignTicket,
    ) {}

    public function handle(Ticket $ticket, ?Model $actor = null): Ticket
    {
        return $this->assignTicket->handle($ticket, null, $actor);
    }
}
