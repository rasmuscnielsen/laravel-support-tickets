<?php

use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Rasmuscnielsen\LaravelSupportTickets\Actions\VectorizeTicketConversation;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Tests\Fixtures\AppMessageType;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('vectorizes a ticket conversation once without regenerating unchanged content', function () {
    config()->set('support-tickets.vectorization.model', 'testing-embedding-model');
    config()->set('support-tickets.enums.message_type', AppMessageType::class);

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, ['subject' => 'Delivery delay']);
    $inbound = SupportTickets::message($ticket, [
        'mail_message_id' => '<workflow-message@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
        'received_at' => now()->subMinutes(10),
        'sent_at' => now()->subMinutes(11),
    ]);
    $inbound->content()->create([
        'text' => 'Where is my order?',
        'full_text' => 'Ignored full text',
    ]);
    $outbound = SupportTickets::message($ticket, [
        'direction' => MessageDirection::Outbound,
        'mail_message_id' => '<outbound@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
        'mail_from' => [['address' => 'support@example.com']],
        'mail_to' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'received_at' => now()->subMinutes(5),
        'sent_at' => now()->subMinutes(6),
    ]);
    $outbound->content()->create([
        'text' => 'Your order is on the way.',
        'full_text' => 'Ignored outbound full text',
    ]);
    $chat = SupportTickets::message($ticket, [
        'type' => AppMessageType::Chat,
        'mail_message_id' => '<chat@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
        'received_at' => now()->subMinutes(7),
        'sent_at' => now()->subMinutes(8),
    ]);
    $chat->content()->create([
        'text' => 'Chat transcript line.',
        'full_text' => 'Ignored chat full text',
    ]);

    $generatedInputs = 0;
    $generatedModels = [];

    Embeddings::fake(function (EmbeddingsPrompt $prompt) use (&$generatedInputs, &$generatedModels) {
        $generatedInputs += count($prompt->inputs);
        $generatedModels[] = $prompt->model;

        return array_map(
            fn () => Embeddings::fakeEmbedding($prompt->dimensions),
            $prompt->inputs,
        );
    });

    app(VectorizeTicketConversation::class)->handle($ticket);
    app(VectorizeTicketConversation::class)->handle($ticket);

    $embedding = Embedding::query()->firstOrFail();

    expect($embedding->chunk_type)->toBe(EmbeddingChunkType::TicketConversation)
        ->and($embedding->ticket->is($ticket))->toBeTrue()
        ->and($embedding->message_id)->toBeNull()
        ->and($embedding->content)->toBe("Delivery delay\n\nWhere is my order?\n\nYour order is on the way.")
        ->and($embedding->meta)->toBeNull()
        ->and(Embedding::query()->count())->toBe(1)
        ->and(Embedding::query()->pluck('embedding_provider')->unique()->all())->toBe(['openai'])
        ->and(Embedding::query()->pluck('embedding_model')->unique()->all())->toBe(['testing-embedding-model'])
        ->and(Embedding::query()->pluck('embedding_dimensions')->unique()->all())->toBe([1536])
        ->and(array_unique($generatedModels))->toBe(['testing-embedding-model'])
        ->and($generatedInputs)->toBe(1);
});

it('stores redacted ticket conversation content in generated embeddings', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, ['subject' => 'Contact request']);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<workflow-message@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ]);
    $message->content()->create([
        'text' => 'Contact me at jane@example.com or +45 12 34 56 78.',
        'full_text' => 'Contact me at jane@example.com or +45 12 34 56 78.',
    ]);

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    app(VectorizeTicketConversation::class)->handle($ticket);

    $embedding = Embedding::query()->firstOrFail();

    expect($embedding->content)->toBe("Contact request\n\nContact me at [redacted-email] or [redacted-phone].")
        ->and($embedding->embedding_model)->toBe('text-embedding-3-small')
        ->and($embedding->meta)->toBeNull();
});

it('only embeds parsed body text without signatures quotes or provider html', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, ['subject' => 'Clean body only']);
    $inbound = SupportTickets::message($ticket, [
        'mail_message_id' => '<clean-inbound@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ]);
    $inbound->content()->create([
        'text' => 'Actual customer body.',
        'signature_text' => 'Customer signature must stay out.',
        'quoted_text' => 'Quoted inbound thread must stay out.',
        'full_text' => "Actual customer body.\n\nCustomer signature must stay out.\n\nQuoted inbound thread must stay out.",
        'full_html' => '<p>Actual customer body.</p><p>Customer signature must stay out.</p><blockquote>Quoted inbound thread must stay out.</blockquote>',
    ]);
    $outbound = SupportTickets::message($ticket, [
        'direction' => MessageDirection::Outbound,
        'mail_message_id' => '<clean-outbound@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
        'sent_at' => now()->addMinute(),
        'received_at' => now()->addMinute(),
    ]);
    $outbound->content()->create([
        'text' => 'Actual team reply.',
        'html' => '<p>Actual team reply.</p>',
        'signature_text' => 'Team signature must stay out.',
        'quoted_text' => 'Generated quote must stay out.',
        'full_text' => "Actual team reply.\n\nTeam signature must stay out.\n\nGenerated quote must stay out.",
        'full_html' => '<p>Actual team reply.</p><p>Team signature must stay out.</p><blockquote>Generated quote must stay out.</blockquote>',
    ]);

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    app(VectorizeTicketConversation::class)->handle($ticket);

    expect(Embedding::query()->firstOrFail()->content)->toBe("Clean body only\n\nActual customer body.\n\nActual team reply.");
});

it('skips tickets without vectorizable conversation content', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, [
        'subject' => " \n ",
    ]);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<empty-reply@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ]);
    $message->content()->create([
        'text' => " \n ",
        'full_text' => 'Ignored full text',
    ]);

    app(VectorizeTicketConversation::class)->handle($ticket);

    expect(Embedding::query()->count())->toBe(0);
});

it('excludes draft messages from ticket conversation content', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, ['subject' => 'Draft check']);
    SupportTickets::message($ticket, [
        'mail_message_id' => '<delivered@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'Delivered body.',
        'full_text' => 'Delivered body.',
    ]);
    SupportTickets::message($ticket, [
        'status' => MessageStatus::Draft,
        'mail_message_id' => '<draft@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'Draft body.',
        'full_text' => 'Draft body.',
    ]);

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    app(VectorizeTicketConversation::class)->handle($ticket);

    expect(Embedding::query()->firstOrFail()->content)->toBe("Draft check\n\nDelivered body.");
});

it('excludes unparsed messages from ticket conversation content', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox, ['subject' => 'Parse check']);
    SupportTickets::message($ticket, [
        'mail_message_id' => '<parsed@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ])->content()->create([
        'text' => 'Parsed body.',
        'full_text' => 'Parsed body.',
    ]);
    SupportTickets::message($ticket, [
        'mail_message_id' => '<pending@example.com>',
        'parse_status' => MessageParseStatus::Pending,
    ])->content()->create([
        'text' => 'Pending body.',
        'full_text' => 'Pending body.',
    ]);

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    app(VectorizeTicketConversation::class)->handle($ticket);

    expect(Embedding::query()->firstOrFail()->content)->toBe("Parse check\n\nParsed body.");
});
