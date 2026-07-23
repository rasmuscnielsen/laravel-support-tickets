<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Ai\Ai;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class FindSimilarTickets
{
    /**
     * @param  (Closure(Builder<Embedding>): void)|null  $filter
     * @return Collection<int, Embedding>
     */
    public function handle(Ticket $ticket, int $limit = 5, ?Closure $filter = null): Collection
    {
        if (! config('support-tickets.vectorization.enabled', false)) {
            return new Collection;
        }

        $provider = $this->providerName();
        $model = $this->modelName($provider);
        $embedding = $ticket->embeddings()
            ->where('chunk_type', EmbeddingChunkType::TicketConversation->value)
            ->where('embedding_provider', $provider)
            ->where('embedding_model', $model)
            ->where('embedding_dimensions', Embedding::VectorDimensions)
            ->whereNotNull('embedding')
            ->first();
        $vector = $embedding?->embedding;

        if (! is_array($vector) || $vector === []) {
            return new Collection;
        }

        return Embedding::query()
            ->with('ticket.latestMessage.content')
            ->select('*')
            ->selectVectorDistance('embedding', $vector, as: 'distance')
            ->where('chunk_type', EmbeddingChunkType::TicketConversation->value)
            ->where('embedding_provider', $provider)
            ->where('embedding_model', $model)
            ->where('embedding_dimensions', Embedding::VectorDimensions)
            ->whereNotNull('embedding')
            ->where('ticket_id', '!=', $ticket->id)
            ->when($filter, fn (Builder $builder) => $filter($builder))
            ->orderByVectorDistance('embedding', $vector)
            ->limit($limit)
            ->get();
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

    protected function providerName(): string
    {
        return $this->provider() ?? (string) config('ai.default_for_embeddings');
    }

    protected function modelName(string $provider): string
    {
        return $this->model() ?? Ai::embeddingProvider($provider)->defaultEmbeddingsModel();
    }
}
