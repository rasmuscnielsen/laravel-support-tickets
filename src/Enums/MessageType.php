<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Enums;

enum MessageType: string
{
    case Email = 'Email';
    case Note = 'Note';
}
