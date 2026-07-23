<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class CreateInternalNote
{
    public function handle(Ticket $ticket, string $text, ?Model $actor = null, ?string $html = null): Message
    {
        $text = trim($text);

        if ($text === '') {
            throw new InvalidArgumentException('Internal note text cannot be empty.');
        }

        return DB::connection($ticket->getConnectionName())->transaction(function () use ($ticket, $text, $actor, $html): Message {
            $message = $ticket->messages()->create([
                'inbox_id' => $ticket->inbox_id,
                'direction' => MessageDirection::Internal,
                'type' => MessageType::Note,
                'parse_status' => MessageParseStatus::Parsed,
                'mail_from' => $this->actorAddress($actor),
                'mail_to' => [],
                'received_at' => now(),
            ]);

            $message->content()->create([
                'text' => $text,
                'html' => $html,
                'full_text' => $text,
                'parser_version' => 'internal-note:1',
                'parsed_at' => now(),
            ]);

            $ticket->recordEvent(TicketEventType::InternalNoteCreated, [
                'message_id' => $message->id,
                'note_id' => $message->id,
                'body_preview' => Str::limit($text, 120),
            ], $actor);

            $ticket->newQuery()
                ->whereKey($ticket->getKey())
                ->update(['updated_at' => now()]);

            return $message->refresh()->load('content');
        });
    }

    protected function actorAddress(?Model $actor): array
    {
        if (! $actor) {
            return [];
        }

        return [[
            'name' => $this->actorName($actor),
            'address' => $this->actorEmail($actor),
        ]];
    }

    protected function actorName(Model $actor): string
    {
        if (method_exists($actor, 'getFilamentName')) {
            return (string) $actor->getFilamentName();
        }

        foreach (['name', 'Name', 'email', 'Email'] as $attribute) {
            $value = $actor->getAttribute($attribute);

            if (filled($value)) {
                return (string) $value;
            }
        }

        return class_basename($actor).' #'.$actor->getKey();
    }

    protected function actorEmail(Model $actor): ?string
    {
        foreach (['email', 'Email'] as $attribute) {
            $value = $actor->getAttribute($attribute);

            if (filled($value)) {
                return (string) $value;
            }
        }

        return null;
    }
}
