<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Enums;

enum TicketStatus: string
{
    case New = 'New';
    case Open = 'Open';
    case Resolved = 'Resolved';
    case Closed = 'Closed';
    case Spam = 'Spam';
}
