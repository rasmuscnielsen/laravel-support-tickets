<?php

use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Rasmuscnielsen\LaravelSupportTickets\Actions\VectorizeTicketConversation;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('creates missing ticket conversation embeddings without re-embedding existing unchanged tickets', function () {
    config()->set('support-tickets.vectorization.enabled', true);
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');

    $inbox = SupportTickets::inbox();
    $existingTicket = SupportTickets::ticket($inbox, ['subject' => 'Already embedded']);
    SupportTickets::message($existingTicket, [
        'mail_message_id' => '<already-embedded@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'Existing content.',
        'full_text' => 'Existing content.',
    ]);

    $missingTicket = SupportTickets::ticket($inbox, ['subject' => 'Needs embedding']);
    SupportTickets::message($missingTicket, [
        'mail_message_id' => '<needs-embedding@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'Missing content.',
        'full_text' => 'Missing content.',
    ]);

    $generatedInputs = 0;

    Embeddings::fake(function (EmbeddingsPrompt $prompt) use (&$generatedInputs) {
        $generatedInputs += count($prompt->inputs);

        return array_map(
            fn () => Embeddings::fakeEmbedding($prompt->dimensions),
            $prompt->inputs,
        );
    });

    app(VectorizeTicketConversation::class)->handle($existingTicket);

    $this->artisan('support-tickets:tickets:vectorize-missing')->assertSuccessful();
    $this->artisan('support-tickets:tickets:vectorize-missing')->assertSuccessful();

    expect($generatedInputs)->toBe(2)
        ->and(Embedding::query()->count())->toBe(2)
        ->and($existingTicket->embeddings()->where('chunk_type', EmbeddingChunkType::TicketConversation->value)->count())->toBe(1)
        ->and($missingTicket->embeddings()->where('chunk_type', EmbeddingChunkType::TicketConversation->value)->count())->toBe(1);
});

it('does not create missing ticket conversation embeddings when vectorization is disabled', function () {
    config()->set('support-tickets.vectorization.enabled', false);

    $ticket = SupportTickets::ticket(SupportTickets::inbox(), ['subject' => 'Disabled embedding']);
    SupportTickets::message($ticket, [
        'mail_message_id' => '<disabled-embedding@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'Do not embed this.',
        'full_text' => 'Do not embed this.',
    ]);

    $this->artisan('support-tickets:tickets:vectorize-missing')->assertSuccessful();

    Embeddings::assertNothingGenerated();

    expect(Embedding::query()->count())->toBe(0);
});

it('repairs missing ticket conversation vectors on existing embedding rows', function () {
    config()->set('support-tickets.vectorization.enabled', true);
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');

    $ticket = SupportTickets::ticket(SupportTickets::inbox(), ['subject' => 'Missing vector']);
    SupportTickets::message($ticket, [
        'mail_message_id' => '<missing-vector@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'This row needs a vector.',
        'full_text' => 'This row needs a vector.',
    ]);

    Embedding::create([
        'ticket_id' => $ticket->id,
        'chunk_type' => EmbeddingChunkType::TicketConversation,
        'embedding_provider' => 'openai',
        'embedding_model' => 'testing-embedding-model',
        'embedding_dimensions' => 1536,
        'content' => 'Missing vector',
        'content_hash' => hash('sha256', 'Missing vector'),
        'embedding' => null,
    ]);

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    $this->artisan('support-tickets:tickets:vectorize-missing')->assertSuccessful();

    expect(Embedding::query()->count())->toBe(1)
        ->and(Embedding::query()->sole()->embedding)->not->toBeNull()
        ->and(Embedding::query()->sole()->content)->toBe("Missing vector\n\nThis row needs a vector.");
});

it('regenerates stale ticket conversation embeddings', function () {
    config()->set('support-tickets.vectorization.enabled', true);
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');

    $ticket = SupportTickets::ticket(SupportTickets::inbox(), ['subject' => 'Stale vector']);
    SupportTickets::message($ticket, [
        'mail_message_id' => '<stale-vector@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'Fresh conversation body.',
        'full_text' => 'Fresh conversation body.',
    ]);

    Embedding::create([
        'ticket_id' => $ticket->id,
        'chunk_type' => EmbeddingChunkType::TicketConversation,
        'embedding_provider' => 'openai',
        'embedding_model' => 'testing-embedding-model',
        'embedding_dimensions' => 1536,
        'content' => 'Old content.',
        'content_hash' => hash('sha256', 'Old content.'),
        'embedding' => Embeddings::fakeEmbedding(1536),
    ]);

    $generatedInputs = 0;

    Embeddings::fake(function (EmbeddingsPrompt $prompt) use (&$generatedInputs) {
        $generatedInputs += count($prompt->inputs);

        return array_map(
            fn () => Embeddings::fakeEmbedding($prompt->dimensions),
            $prompt->inputs,
        );
    });

    $this->artisan('support-tickets:tickets:vectorize-missing')->assertSuccessful();
    $this->artisan('support-tickets:tickets:vectorize-missing')->assertSuccessful();

    expect($generatedInputs)->toBe(1)
        ->and(Embedding::query()->count())->toBe(1)
        ->and(Embedding::query()->sole()->content)->toBe("Stale vector\n\nFresh conversation body.");
});

it('repairs ticket conversation embeddings with stale dimensions', function () {
    config()->set('support-tickets.vectorization.enabled', true);
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');

    $ticket = SupportTickets::ticket(SupportTickets::inbox(), ['subject' => 'Wrong dimensions']);
    SupportTickets::message($ticket, [
        'mail_message_id' => '<wrong-dimensions@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'Correct content.',
        'full_text' => 'Correct content.',
    ]);

    $content = "Wrong dimensions\n\nCorrect content.";

    Embedding::create([
        'ticket_id' => $ticket->id,
        'chunk_type' => EmbeddingChunkType::TicketConversation,
        'embedding_provider' => 'openai',
        'embedding_model' => 'testing-embedding-model',
        'embedding_dimensions' => 12,
        'content' => $content,
        'content_hash' => hash('sha256', $content),
        'embedding' => Embeddings::fakeEmbedding(1536),
    ]);

    $generatedInputs = 0;

    Embeddings::fake(function (EmbeddingsPrompt $prompt) use (&$generatedInputs) {
        $generatedInputs += count($prompt->inputs);

        return array_map(
            fn () => Embeddings::fakeEmbedding($prompt->dimensions),
            $prompt->inputs,
        );
    });

    $this->artisan('support-tickets:tickets:vectorize-missing')->assertSuccessful();

    expect($generatedInputs)->toBe(1)
        ->and(Embedding::query()->sole()->embedding_dimensions)->toBe(1536);
});

it('clears stale ticket conversation embeddings when content becomes empty', function () {
    config()->set('support-tickets.vectorization.enabled', true);
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');

    $ticket = SupportTickets::ticket(SupportTickets::inbox(), ['subject' => ' ']);

    Embedding::create([
        'ticket_id' => $ticket->id,
        'chunk_type' => EmbeddingChunkType::TicketConversation,
        'embedding_provider' => 'openai',
        'embedding_model' => 'testing-embedding-model',
        'embedding_dimensions' => 1536,
        'content' => 'Old content.',
        'content_hash' => hash('sha256', 'Old content.'),
        'embedding' => Embeddings::fakeEmbedding(1536),
    ]);

    $this->artisan('support-tickets:tickets:vectorize-missing')->assertSuccessful();

    Embeddings::assertNothingGenerated();

    expect(Embedding::query()->count())->toBe(0);
});
