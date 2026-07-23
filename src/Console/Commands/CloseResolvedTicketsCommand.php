<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Console\Commands;

use Illuminate\Console\Command;
use Rasmuscnielsen\LaravelSupportTickets\Actions\CloseTicket;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class CloseResolvedTicketsCommand extends Command
{
    protected $signature = 'support-tickets:tickets:close-resolved';

    protected $description = 'Close resolved support tickets after the configured age.';

    public function handle(CloseTicket $closeTicket): int
    {
        if (! config('support-tickets.auto_close_resolved_tickets.enabled', true)) {
            $this->components->info('Auto-closing resolved support tickets is disabled.');

            return self::SUCCESS;
        }

        $closed = 0;
        $cutoff = now('UTC')->subDays((int) config('support-tickets.auto_close_resolved_tickets.after_days', 7));

        Ticket::query()
            ->where('status', TicketStatus::Resolved->value)
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '<=', $cutoff)
            ->chunkById(50, function ($tickets) use (&$closed, $closeTicket, $cutoff): void {
                foreach ($tickets as $ticket) {
                    $wasClosed = $ticket->getConnection()->transaction(function () use ($closeTicket, $cutoff, $ticket): bool {
                        $ticket = Ticket::query()
                            ->whereKey($ticket->id)
                            ->where('status', TicketStatus::Resolved->value)
                            ->whereNotNull('resolved_at')
                            ->where('resolved_at', '<=', $cutoff)
                            ->lockForUpdate()
                            ->first();

                        if (! $ticket) {
                            return false;
                        }

                        $closeTicket->handle($ticket);

                        return true;
                    });

                    if ($wasClosed) {
                        $closed++;
                    }
                }
            });

        $this->components->info("Closed {$closed} resolved support ticket(s).");

        return self::SUCCESS;
    }
}
