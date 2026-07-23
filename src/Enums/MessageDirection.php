<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Enums;

enum MessageDirection: string
{
    case Inbound = 'Inbound';
    case Outbound = 'Outbound';
    case Internal = 'Internal';
}
