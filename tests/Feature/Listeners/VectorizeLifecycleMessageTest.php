<?php

use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UpsertTicketDraft;
use Rasmuscnielsen\LaravelSupportTickets\Enums\EmbeddingChunkType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Events\InboundMessageReceived;
use Rasmuscnielsen\LaravelSupportTickets\Events\OutboundMessageSent;
use Rasmuscnielsen\LaravelSupportTickets\Listeners\VectorizeLifecycleMessage;
use Rasmuscnielsen\LaravelSupportTickets\Models\Embedding;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('queues lifecycle message vectorization only when enabled', function () {
    config()->set('support-tickets.vectorization.enabled', false);

    Queue::fake();

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $inbound = SupportTickets::message($ticket, [
        'mail_message_id' => '<workflow-message@example.com>',
    ]);
    $inbound->content()->create([
        'text' => 'Where is my order?',
        'full_text' => 'Where is my order?',
    ]);

    event(new InboundMessageReceived($inbound));

    Queue::assertNotPushed(CallQueuedListener::class);

    $outbound = SupportTickets::message($ticket, [
        'direction' => MessageDirection::Outbound,
        'mail_message_id' => '<lifecycle-outbound@example.com>',
        'mail_from' => [['address' => 'support@example.com']],
        'mail_to' => [['address' => 'jane@example.com', 'name' => 'Jane']],
    ]);
    $outbound->content()->create([
        'text' => 'Your order is on the way.',
        'full_text' => 'Your order is on the way.',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $inbound, 'Your order is on the way.', null, [
        'created_by_type' => 'system',
    ]);

    config()->set('support-tickets.vectorization.enabled', true);

    event(new InboundMessageReceived($inbound));
    event(new OutboundMessageSent($outbound, $draft));

    Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === VectorizeLifecycleMessage::class
        && $job->data[0]->message->is($inbound));
    Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === VectorizeLifecycleMessage::class
        && $job->data[0]->message->is($outbound));
    Queue::assertPushed(CallQueuedListener::class, 2);
});

it('vectorizes the lifecycle event message', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<listener-message@example.com>',
        'parse_status' => MessageParseStatus::Parsed,
    ]);
    $message->content()->create([
        'text' => 'Where is my order?',
        'full_text' => 'Where is my order?',
    ]);

    Embeddings::fake(fn (EmbeddingsPrompt $prompt) => array_map(
        fn () => Embeddings::fakeEmbedding($prompt->dimensions),
        $prompt->inputs,
    ));

    app(VectorizeLifecycleMessage::class)->handle(new InboundMessageReceived($message));

    $embedding = Embedding::query()->firstOrFail();

    expect($embedding->chunk_type)->toBe(EmbeddingChunkType::TicketConversation)
        ->and($embedding->ticket->is($ticket))->toBeTrue()
        ->and($embedding->message_id)->toBeNull();
});
