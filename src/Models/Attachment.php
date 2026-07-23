<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    use Concerns\UsesSupportTicketsConnection;

    protected $table = 'support_attachments';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_inline' => 'boolean',
            'meta' => 'array',
            'size' => 'integer',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
