<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Casts;

use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;

/**
 * Casts Message::$type to the enum configured in support-tickets.enums.message_type.
 */
class MessageTypeCast extends ConfiguredEnumCast
{
    public function __construct()
    {
        parent::__construct('message_type', MessageType::class);
    }
}
