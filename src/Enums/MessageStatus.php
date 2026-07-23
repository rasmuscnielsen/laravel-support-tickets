<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Enums;

enum MessageStatus: string
{
    case Draft = 'Draft';
    case Scheduled = 'Scheduled';
    case Queued = 'Queued';
    case Sending = 'Sending';
    case FailedSending = 'FailedSending';
    case Sent = 'Sent';
    case Received = 'Received';
}
