<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;

class Embedding extends Model
{
    public const int VectorDimensions = 1536;

    use Concerns\UsesSupportTicketsConnection;

    protected $table = 'support_embeddings';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'chunk_type' => EmbeddingChunkType::class,
            'embedding_dimensions' => 'integer',
            'embedding' => 'array',
            'meta' => 'array',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
