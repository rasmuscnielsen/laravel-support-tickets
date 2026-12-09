<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Casts;

use BackedEnum;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;

/**
 * Casts TicketEvent::$type to the enum configured in support-tickets.enums.ticket_event_type.
 * Arrays keep the backing value, as they did with the native enum cast this replaces.
 */
class TicketEventTypeCast extends ConfiguredEnumCast implements SerializesCastableAttributes
{
    public function __construct()
    {
        parent::__construct('ticket_event_type', TicketEventType::class);
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): string|int|null
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
