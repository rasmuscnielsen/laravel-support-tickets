<?php

use Illuminate\Support\Facades\DB;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Rasmuscnielsen\LaravelSupportTickets\Actions\FindSimilarTickets;
use Rasmuscnielsen\LaravelSupportTickets\Actions\VectorizeTicketConversation;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Similarity search requires Postgres with pgvector.');
    }
});

it('finds similar tickets from the current ticket conversation embedding for the configured model only', function () {
    config()->set('support-tickets.vectorization.enabled', true);
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    $inbox = SupportTickets::inbox();
    $currentTicket = SupportTickets::ticket($inbox, [
        'subject' => 'Current delayed order',
    ]);
    $currentMessage = SupportTickets::message($currentTicket, [
        'mail_message_id' => '<current-message@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ]);
    $currentMessage->content()->create([
        'text' => 'My order has not arrived yet.',
        'full_text' => 'My order has not arrived yet.',
    ]);

    $oldTicket = SupportTickets::ticket($inbox, [
        'subject' => 'Old embedding',
    ]);
    Embedding::create([
        'ticket_id' => $oldTicket->id,
        'chunk_type' => EmbeddingChunkType::TicketConversation,
        'embedding_provider' => 'openai',
        'embedding_model' => 'old-embedding-model',
        'embedding_dimensions' => Embedding::VectorDimensions,
        'content' => 'My order has not arrived yet.',
        'content_hash' => hash('sha256', 'My order has not arrived yet.'),
        'embedding' => Embeddings::fakeEmbedding(Embedding::VectorDimensions),
    ]);

    $similarTicket = SupportTickets::ticket($inbox, [
        'subject' => 'Delayed order',
    ]);
    $message = SupportTickets::message($similarTicket, [
        'mail_message_id' => '<workflow-message@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ]);
    $message->content()->create([
        'text' => 'My order has not arrived yet.',
        'full_text' => 'My order has not arrived yet.',
    ]);

    app(VectorizeTicketConversation::class)->handle($currentTicket);
    app(VectorizeTicketConversation::class)->handle($similarTicket);
    Embeddings::fake()->preventStrayEmbeddings();

    $matches = app(FindSimilarTickets::class)->handle($currentTicket);

    expect($matches)->toHaveCount(1)
        ->and($matches->first()->ticket->is($similarTicket))->toBeTrue()
        ->and($matches->first()->embedding_model)->toBe('testing-embedding-model')
        ->and($matches->first()->getAttribute('distance'))->not->toBeNull();
});

it('does not generate search embeddings while vectorization is disabled', function () {
    config()->set('support-tickets.vectorization.enabled', false);

    $matches = app(FindSimilarTickets::class)->handle(SupportTickets::ticket(SupportTickets::inbox()));

    expect($matches)->toHaveCount(0);

    Embeddings::assertNothingGenerated();
});

it('returns no matches when the current ticket has no conversation embedding', function () {
    config()->set('support-tickets.vectorization.enabled', true);

    $inbox = SupportTickets::inbox();
    $currentTicket = SupportTickets::ticket($inbox, ['subject' => 'Current ticket']);
    $similarTicket = SupportTickets::ticket($inbox, ['subject' => 'Similar ticket']);
    $vectorizer = app(VectorizeTicketConversation::class);
    $provider = $vectorizer->providerName();
    Embedding::create([
        'ticket_id' => $similarTicket->id,
        'chunk_type' => EmbeddingChunkType::TicketConversation,
        'embedding_provider' => $provider,
        'embedding_model' => $vectorizer->modelName($provider),
        'embedding_dimensions' => Embedding::VectorDimensions,
        'content' => 'My order has not arrived either.',
        'content_hash' => hash('sha256', 'My order has not arrived either.'),
        'embedding' => Embeddings::fakeEmbedding(Embedding::VectorDimensions),
    ]);

    $matches = app(FindSimilarTickets::class)->handle($currentTicket);

    expect($matches)->toHaveCount(0);

    Embeddings::assertNothingGenerated();
});
