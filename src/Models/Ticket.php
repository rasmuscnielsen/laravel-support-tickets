<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Arr;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketPriority;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;

class Ticket extends Model
{
    use Concerns\UsesSupportTicketsConnection;

    protected $table = 'support_tickets';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'due_at' => 'datetime',
            'first_response_at' => 'datetime',
            'last_customer_response_at' => 'datetime',
            'last_team_response_at' => 'datetime',
            'opened_at' => 'datetime',
            'priority' => TicketPriority::class,
            'resolved_at' => 'datetime',
            'status' => TicketStatus::class,
            'tags' => 'array',
        ];
    }

    public function inbox(): BelongsTo
    {
        return $this->belongsTo(Inbox::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany('received_at');
    }

    public function latestDeliveredMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'latest_delivered_message_id');
    }

    public function drafts(): HasMany
    {
        return $this->messages()->drafts();
    }

    public function deliveredMessages(): HasMany
    {
        return $this->messages()->delivered();
    }

    public function requester(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignee(): MorphTo
    {
        return $this->morphTo();
    }

    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class);
    }

    public function embeddings(): HasMany
    {
        return $this->hasMany(Embedding::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [
            TicketStatus::New->value,
            TicketStatus::Open->value,
            TicketStatus::Resolved->value,
        ]);
    }

    public function recordEvent(TicketEventType $type, array $properties = [], ?Model $actor = null): TicketEvent
    {
        $messageId = Arr::pull($properties, 'message_id');
        $actorType = Arr::pull($properties, 'actor_type');
        $actorId = Arr::pull($properties, 'actor_id');

        if ($actor) {
            $actorType = $actor->getMorphClass();
            $actorId = $actor->getKey();
        }

        return $this->events()->create([
            'inbox_id' => $this->inbox_id,
            'message_id' => $messageId,
            'type' => $type,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'properties' => $properties,
            'occurred_at' => now(),
        ]);
    }
}
