<?php

namespace Tests\Fixtures;

use Rasmuscnielsen\LaravelSupportTickets\Events\InboundMessageReceived;

class PackageLifecycleListener
{
    public function handle(InboundMessageReceived $event): void {}
}
