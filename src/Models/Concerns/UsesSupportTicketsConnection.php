<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Models\Concerns;

trait UsesSupportTicketsConnection
{
    public function getConnectionName(): ?string
    {
        return config('support-tickets.database_connection') ?? parent::getConnectionName();
    }
}
