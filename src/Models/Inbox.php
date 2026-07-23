<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Rasmuscnielsen\LaravelSupportTickets\Support\InboxConfiguration;

class Inbox extends Model
{
    use Concerns\UsesSupportTicketsConnection;

    protected $table = 'support_inboxes';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_synced_at' => 'datetime',
            'profile' => 'string',
            'sync_cursor' => 'string',
        ];
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'inbox_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'inbox_id');
    }

    public function drafts(): HasMany
    {
        return $this->messages()->drafts();
    }

    public function deliveredMessages(): HasMany
    {
        return $this->messages()->delivered();
    }

    public function senderAddresses(): array
    {
        return InboxConfiguration::for($this)->senderAddresses();
    }
}
