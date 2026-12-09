<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Rasmuscnielsen\LaravelSupportTickets\Casts\TicketEventTypeCast;

class TicketEvent extends Model
{
    use Concerns\UsesSupportTicketsConnection;

    protected $table = 'support_ticket_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'properties' => 'array',
            'type' => TicketEventTypeCast::class,
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function inbox(): BelongsTo
    {
        return $this->belongsTo(Inbox::class);
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
