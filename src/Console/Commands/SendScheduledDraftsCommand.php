<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Console\Commands;

use Illuminate\Console\Command;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Jobs\SendDraft;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;

class SendScheduledDraftsCommand extends Command
{
    protected $signature = 'support-tickets:drafts:send-scheduled';

    protected $description = 'Queue due scheduled support ticket drafts for sending.';

    public function handle(): int
    {
        $queued = 0;
        $now = now('UTC');

        Message::query()
            ->drafts()
            ->where('status', MessageStatus::Scheduled->value)
            ->where('scheduled_send_at', '<=', $now)
            ->chunkById(50, function ($drafts) use (&$queued, $now): void {
                foreach ($drafts as $draft) {
                    if ($this->hasNewerInboundCustomerMessage($draft)) {
                        continue;
                    }

                    $updated = Message::query()
                        ->whereKey($draft->id)
                        ->where('status', MessageStatus::Scheduled->value)
                        ->where('scheduled_send_at', '<=', $now)
                        ->update([
                            'status' => MessageStatus::Queued->value,
                            'updated_at' => now(),
                        ]);

                    if (! $updated) {
                        continue;
                    }

                    SendDraft::dispatch($draft->fresh())->afterCommit();
                    $queued++;
                }
            });

        $this->components->info("Queued {$queued} scheduled support ticket draft(s).");

        return self::SUCCESS;
    }

    protected function hasNewerInboundCustomerMessage(Message $draft): bool
    {
        $cutoff = $draft->updated_at ?? $draft->created_at;

        if (! $cutoff) {
            return false;
        }

        return $draft->ticket()
            ->first()
            ?->messages()
            ->whereKeyNot($draft->id)
            ->where('direction', MessageDirection::Inbound->value)
            ->where('type', MessageType::Email->value)
            ->where(function ($query) use ($cutoff): void {
                $query
                    ->where('received_at', '>', $cutoff)
                    ->orWhere(function ($query) use ($cutoff): void {
                        $query
                            ->whereNull('received_at')
                            ->where('created_at', '>', $cutoff);
                    });
            })
            ->exists() ?? false;
    }
}
