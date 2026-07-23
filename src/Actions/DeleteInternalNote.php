<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;

class DeleteInternalNote
{
    public function handle(Message $note, ?Model $actor = null): void
    {
        if (! $note->exists) {
            return;
        }

        $this->ensureInternalNote($note);

        DB::connection($note->getConnectionName())->transaction(function () use ($note, $actor): void {
            $ticket = $note->ticket;
            $text = trim((string) ($note->content?->text ?? ''));

            $ticket->recordEvent(TicketEventType::InternalNoteDeleted, [
                'message_id' => $note->id,
                'note_id' => $note->id,
                'body_preview' => Str::limit($text, 120),
            ], $actor);

            $ticket->newQuery()
                ->whereKey($ticket->getKey())
                ->update(['updated_at' => now()]);
            $note->delete();
        });
    }

    protected function ensureInternalNote(Message $note): void
    {
        if ($note->direction !== MessageDirection::Internal || ! $note->isNote() || ! $note->ticket) {
            throw new InvalidArgumentException('Message is not an internal note.');
        }
    }
}
