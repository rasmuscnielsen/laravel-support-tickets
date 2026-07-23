<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageContent extends Model
{
    use Concerns\UsesSupportTicketsConnection;

    protected $table = 'support_message_contents';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'parsed_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
