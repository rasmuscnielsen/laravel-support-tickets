<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Enums;

enum MessageParseStatus: string
{
    case Pending = 'Pending';
    case Parsed = 'Parsed';
    case Failed = 'Failed';
}
