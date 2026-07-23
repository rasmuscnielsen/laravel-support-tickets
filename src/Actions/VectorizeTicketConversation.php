<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Ai;
use Laravel\Ai\Embeddings;
use Rasmuscnielsen\LaravelSupportTickets\Contracts\RedactsSupportTicketContent;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class VectorizeTicketConversation
{
    public function __construct(
        protected RedactsSupportTicketContent $redactor,
    ) {}

    public function handle(Ticket $ticket): void
    {
        $provider = $this->providerName();
        $model = $this->modelName($provider);
        $content = $this->vectorizableContent($ticket);

        if ($content === '') {
            $this->embeddingQuery($ticket, $provider, $model)->delete();

            return;
        }

        $contentHash = hash('sha256', $content);

        $embedding = $this->embeddingQuery($ticket, $provider, $model)->firstOrNew();

        if ($embedding->exists
            && $embedding->content_hash === $contentHash
            && $embedding->embedding !== null
            && $embedding->embedding_dimensions === Embedding::VectorDimensions) {
            return;
        }

        $response = Embeddings::for([$content])
            ->dimensions(Embedding::VectorDimensions)
            ->cache()
            ->generate($this->provider(), $this->model());

        $embedding->fill([
            'ticket_id' => $ticket->id,
            'message_id' => null,
            'chunk_type' => EmbeddingChunkType::TicketConversation->value,
            'content' => $content,
            'content_hash' => $contentHash,
            'embedding_provider' => $response->meta->provider,
            'embedding_model' => $response->meta->model,
            'embedding_dimensions' => Embedding::VectorDimensions,
            'embedding' => $response->embeddings[0],
        ])->save();
    }

    protected function embeddingQuery(Ticket $ticket, string $provider, string $model): Builder
    {
        return Embedding::query()->where([
            'ticket_id' => $ticket->id,
            'chunk_type' => EmbeddingChunkType::TicketConversation->value,
            'embedding_provider' => $provider,
            'embedding_model' => $model,
        ]);
    }

    public function contentHash(Ticket $ticket): ?string
    {
        $content = $this->vectorizableContent($ticket);

        return $content === '' ? null : hash('sha256', $content);
    }

    public function vectorizableContent(Ticket $ticket): string
    {
        $content = $this->content($ticket);

        if ($content === '') {
            return '';
        }

        return trim($this->redactor->redact($content));
    }

    protected function content(Ticket $ticket): string
    {
        $messages = $ticket->messages()
            ->with('content')
            ->where('parse_status', MessageParseStatus::Parsed->value)
            ->where('type', MessageType::Email->value)
            ->orderBy('received_at')
            ->orderBy('sent_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->reject(fn (Message $message): bool => $message->isDraft())
            ->map(fn (Message $message): string => trim((string) $message->content?->text))
            ->filter()
            ->all();

        return collect([
            trim((string) $ticket->subject),
            ...$messages,
        ])->filter(fn (string $content): bool => $content !== '')->implode("\n\n");
    }

    protected function provider(): ?string
    {
        $provider = config('support-tickets.vectorization.provider');

        return filled($provider) ? (string) $provider : null;
    }

    protected function model(): ?string
    {
        $model = config('support-tickets.vectorization.model');

        return filled($model) ? (string) $model : null;
    }

    public function providerName(): string
    {
        return $this->provider() ?? (string) config('ai.default_for_embeddings');
    }

    public function modelName(string $provider): string
    {
        return $this->model() ?? Ai::embeddingProvider($provider)->defaultEmbeddingsModel();
    }
}
