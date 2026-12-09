<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Casts;

use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;

/**
 * Casts TicketEvent::$type to the enum configured in support-tickets.enums.ticket_event_type.
 */
class TicketEventTypeCast extends ConfiguredEnumCast
{
    public function __construct()
    {
        parent::__construct('ticket_event_type', TicketEventType::class);
    }
}
