<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;
use Rasmuscnielsen\LaravelSupportTickets\Support\MessageIds;

class ResolveMessageThread
{
    public function handle(Message $message): ?Ticket
    {
        if ($message->ticket_id) {
            return $message->ticket;
        }

        $parent = $this->findParentMessage($message);

        if ($parent) {
            $message->forceFill([
                'parent_id' => $parent->id,
                'ticket_id' => $parent->ticket_id,
                'thread_confidence' => 1.0,
            ])->save();

            return $parent->ticket;
        }

        return null;
    }

    protected function findParentMessage(Message $message): ?Message
    {
        $messageIds = collect($message->mail_references)
            ->push($message->mail_in_reply_to_message_id)
            ->filter()
            ->flatMap(fn (string $messageId): array => MessageIds::variants($messageId))
            ->unique()
            ->values();

        if ($messageIds->isEmpty()) {
            return null;
        }

        return Message::query()
            ->where('inbox_id', $message->inbox_id)
            ->whereIn('mail_message_id', $messageIds)
            ->whereNotNull('ticket_id')
            ->latest('sent_at')
            ->first();
    }
}
