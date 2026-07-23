<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Console\Commands;

use Illuminate\Console\Command;
use Rasmuscnielsen\LaravelSupportTickets\Jobs\SyncInboxMessages;
use Rasmuscnielsen\LaravelSupportTickets\Models\Inbox;

class SyncInboxCommand extends Command
{
    protected $signature = 'support-tickets:inbox:sync {inbox? : Inbox id, profile, or sender address} {--sync : Run synchronously}';

    protected $description = 'Poll configured support inboxes';

    public function handle(): int
    {
        $inboxes = Inbox::query()
            ->where('enabled', true)
            ->get()
            ->when($this->argument('inbox'), function ($inboxes, string $inbox) {
                $inbox = mb_strtolower($inbox);

                return $inboxes->filter(fn (Inbox $configuredInbox): bool => ctype_digit($inbox)
                    ? $configuredInbox->id === (int) $inbox
                    : mb_strtolower((string) $configuredInbox->profile) === $inbox
                        || in_array($inbox, $configuredInbox->senderAddresses(), true));
            });

        if ($inboxes->isEmpty()) {
            $this->warn('No enabled support inboxes matched.');

            return self::SUCCESS;
        }

        foreach ($inboxes as $inbox) {
            if ($this->option('sync')) {
                SyncInboxMessages::dispatchSync($inbox);
            } else {
                SyncInboxMessages::dispatch($inbox);
            }
        }

        $this->info("Queued polling for {$inboxes->count()} support inbox(es).");

        return self::SUCCESS;
    }
}
