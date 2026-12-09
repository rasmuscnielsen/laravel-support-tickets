<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Arr;
use Rasmuscnielsen\LaravelSupportTickets\Casts\MessageTypeCast;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\SenderAuthentication;

/**
 * @property ?MessageStatus $status
 * @property ?array $mail_from
 * @property ?array $mail_to
 * @property ?string $mail_raw_mime
 */
class Message extends Model
{
    use Concerns\UsesSupportTicketsConnection;

    protected $table = 'support_messages';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'mail_bcc' => 'array',
            'mail_cc' => 'array',
            'mail_from' => 'array',
            'mail_references' => 'array',
            'mail_reply_to' => 'array',
            'mail_to' => 'array',
            'parse_status' => MessageParseStatus::class,
            'received_at' => 'datetime',
            'scheduled_send_at' => 'datetime',
            'sent_at' => 'datetime',
            'status' => MessageStatus::class,
            'thread_confidence' => 'float',
            'type' => MessageTypeCast::class,
        ];
    }

    public function inbox(): BelongsTo
    {
        return $this->belongsTo(Inbox::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function content(): HasOne
    {
        return $this->hasOne(MessageContent::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function embeddings(): HasMany
    {
        return $this->hasMany(Embedding::class);
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo('created_by');
    }

    public function parentMessage(): BelongsTo
    {
        return $this->parent();
    }

    public function scopeDrafts(Builder $query): Builder
    {
        return $query->whereIn('status', [
            MessageStatus::Draft->value,
            MessageStatus::Scheduled->value,
            MessageStatus::Queued->value,
            MessageStatus::Sending->value,
            MessageStatus::FailedSending->value,
        ]);
    }

    public function scopeDelivered(Builder $query): Builder
    {
        return $query->whereIn('status', [
            MessageStatus::Sent->value,
            MessageStatus::Received->value,
        ]);
    }

    public function isEmail(): bool
    {
        return $this->type?->value === MessageType::Email->value;
    }

    public function isNote(): bool
    {
        return $this->type?->value === MessageType::Note->value;
    }

    public function isDraft(): bool
    {
        return in_array($this->status, [
            MessageStatus::Draft,
            MessageStatus::Scheduled,
            MessageStatus::Queued,
            MessageStatus::Sending,
            MessageStatus::FailedSending,
        ], true);
    }

    public function isDelivered(): bool
    {
        return in_array($this->status, [
            MessageStatus::Sent,
            MessageStatus::Received,
        ], true);
    }

    public function firstFromAddress(): ?string
    {
        return $this->firstAddressFrom($this->mail_from);
    }

    public function senderAuthentication(): SenderAuthentication
    {
        return SenderAuthentication::fromRawMime($this->mail_raw_mime, $this->firstFromAddress());
    }

    public function firstToAddress(): ?string
    {
        return $this->firstAddressFrom($this->mail_to);
    }

    public function firstFromName(): ?string
    {
        return $this->firstNameFrom($this->mail_from);
    }

    protected function firstAddressFrom(mixed $addresses): ?string
    {
        $address = Arr::first(Arr::wrap($addresses));

        if (is_string($address)) {
            return $address;
        }

        if (is_array($address)) {
            return $address['address'] ?? null;
        }

        return null;
    }

    protected function firstNameFrom(mixed $addresses): ?string
    {
        $address = Arr::first(Arr::wrap($addresses));

        return is_array($address) ? ($address['name'] ?? null) : null;
    }
}
