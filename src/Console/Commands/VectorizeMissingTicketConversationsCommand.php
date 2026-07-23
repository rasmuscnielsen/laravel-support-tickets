<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Console\Commands;

use Illuminate\Console\Command;
use Rasmuscnielsen\LaravelSupportTickets\Actions\VectorizeTicketConversation;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Rasmuscnielsen\LaravelSupportTickets\Models\Ticket;

class VectorizeMissingTicketConversationsCommand extends Command
{
    protected $signature = 'support-tickets:tickets:vectorize-missing {--chunk=100 : Number of tickets to load per chunk}';

    protected $description = 'Generate missing support ticket conversation embeddings.';

    public function handle(VectorizeTicketConversation $vectorizeTicketConversation): int
    {
        if (! config('support-tickets.vectorization.enabled', false)) {
            $this->components->warn('Support ticket vectorization is disabled.');

            return self::SUCCESS;
        }

        $provider = $vectorizeTicketConversation->providerName();
        $model = $vectorizeTicketConversation->modelName($provider);
        $processed = 0;

        Ticket::query()
            ->lazyById((int) $this->option('chunk'))
            ->each(function (Ticket $ticket) use ($provider, $model, $vectorizeTicketConversation, &$processed): void {
                $embedding = $ticket->embeddings()
                    ->where('chunk_type', EmbeddingChunkType::TicketConversation->value)
                    ->where('embedding_provider', $provider)
                    ->where('embedding_model', $model)
                    ->first();
                $contentHash = $vectorizeTicketConversation->contentHash($ticket);

                if ($contentHash === null && $embedding === null) {
                    return;
                }

                if ($embedding?->embedding !== null
                    && $embedding->content_hash === $contentHash
                    && $embedding->embedding_dimensions === Embedding::VectorDimensions) {
                    return;
                }

                $vectorizeTicketConversation->handle($ticket);
                $processed++;
            });

        $this->components->info("Processed {$processed} support ticket(s).");

        return self::SUCCESS;
    }
}
