<?php

use Illuminate\Support\Facades\Queue;
use Rasmuscnielsen\LaravelSupportTickets\Jobs\SyncInboxMessages;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('syncs an inbox by sender address without casting the address to an id', function () {
    Queue::fake();

    config()->set('support-tickets.profiles.team.sender.address', 'team@example.com');
    config()->set('support-tickets.profiles.other.sender.address', 'other@example.com');

    $inbox = SupportTickets::inbox([
        'name' => 'Example support',
        'profile' => 'team',
    ]);

    SupportTickets::inbox([
        'name' => 'Other support',
        'profile' => 'other',
    ]);

    $this->artisan('support-tickets:inbox:sync', ['inbox' => 'team@example.com'])->assertSuccessful();

    Queue::assertPushed(SyncInboxMessages::class, fn (SyncInboxMessages $job): bool => $job->inbox->is($inbox));
    Queue::assertPushed(SyncInboxMessages::class, 1);
});

it('does not poll disabled inboxes', function () {
    Queue::fake();

    config()->set('support-tickets.profiles.disabled.sender.address', 'disabled@example.com');

    SupportTickets::inbox([
        'profile' => 'disabled',
        'enabled' => false,
    ]);

    $this->artisan('support-tickets:inbox:sync', ['inbox' => 'disabled@example.com'])
        ->expectsOutput('No enabled support inboxes matched.')
        ->assertSuccessful();

    Queue::assertNothingPushed();
});
