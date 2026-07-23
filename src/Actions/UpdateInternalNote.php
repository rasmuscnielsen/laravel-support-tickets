<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;

class UpdateInternalNote
{
    public function handle(Message $note, string $text, ?Model $actor = null): Message
    {
        $this->ensureInternalNote($note);

        $text = trim($text);

        if ($text === '') {
            throw new InvalidArgumentException('Internal note text cannot be empty.');
        }

        return DB::connection($note->getConnectionName())->transaction(function () use ($note, $text, $actor): Message {
            $previous = trim((string) ($note->content?->text ?? ''));

            $note->content()->updateOrCreate([], [
                'text' => $text,
                'html' => null,
                'full_text' => $text,
                'parser_version' => 'internal-note:1',
                'parsed_at' => now(),
            ]);

            if ($previous !== $text) {
                $note->ticket->recordEvent(TicketEventType::InternalNoteUpdated, [
                    'message_id' => $note->id,
                    'note_id' => $note->id,
                    'previous_preview' => Str::limit($previous, 120),
                    'body_preview' => Str::limit($text, 120),
                ], $actor);

                $note->ticket->newQuery()
                    ->whereKey($note->ticket->getKey())
                    ->update(['updated_at' => now()]);
            }

            return $note->refresh()->load('content');
        });
    }

    protected function ensureInternalNote(Message $note): void
    {
        if ($note->direction !== MessageDirection::Internal || ! $note->isNote() || ! $note->ticket) {
            throw new InvalidArgumentException('Message is not an internal note.');
        }
    }
}
