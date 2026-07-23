<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Enums;

enum TicketPriority: string
{
    case Low = 'Low';
    case Normal = 'Normal';
    case High = 'High';
    case Urgent = 'Urgent';
}
