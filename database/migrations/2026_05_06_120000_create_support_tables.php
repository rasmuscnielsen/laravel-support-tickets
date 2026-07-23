<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('support-tickets.database_connection');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $isPostgres = $schema->getConnection()->getDriverName() === 'pgsql';

        if ($isPostgres) {
            $schema->ensureVectorExtensionExists();
        }

        $schema->create('support_inboxes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('profile')->nullable()->index();
            $table->boolean('enabled')->nullable();
            $table->string('sync_cursor')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        $schema->create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inbox_id')->nullable()->constrained('support_inboxes')->cascadeOnUpdate()->nullOnDelete();
            $table->string('status')->nullable()->index();
            $table->string('priority')->nullable()->index();
            $table->string('subject')->nullable();
            $table->string('requester_email')->nullable()->index();
            $table->string('requester_name')->nullable();
            $table->string('requester_type')->nullable();
            $table->unsignedBigInteger('requester_id')->nullable();
            $table->string('assignee_type')->nullable();
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->string('context_type')->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->json('tags')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('last_customer_response_at')->nullable();
            $table->timestamp('last_team_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamps();

            $table->index(['requester_type', 'requester_id']);
            $table->index(['assignee_type', 'assignee_id']);
            $table->index(['context_type', 'context_id']);
        });

        $schema->create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inbox_id')->nullable()->constrained('support_inboxes')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained('support_tickets')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('support_messages')->cascadeOnUpdate()->nullOnDelete();
            $table->string('direction')->nullable()->index();
            $table->string('type')->nullable()->index();
            $table->string('status')->nullable()->index();
            $table->string('parse_status')->nullable()->index();
            $table->text('subject')->nullable();
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->json('mail_from')->nullable();
            $table->json('mail_to')->nullable();
            $table->json('mail_cc')->nullable();
            $table->json('mail_bcc')->nullable();
            $table->json('mail_reply_to')->nullable();
            $table->string('mail_message_id')->nullable()->unique();
            $table->string('mail_in_reply_to_message_id')->nullable()->index();
            $table->json('mail_references')->nullable();
            $table->longText('mail_raw_mime')->nullable();
            $table->string('mail_provider')->nullable()->index();
            $table->string('mail_provider_message_id')->nullable()->index();
            $table->string('mail_folder')->nullable()->index();
            $table->string('mail_uid')->nullable()->index();
            $table->string('thread_key')->nullable()->index();
            $table->decimal('thread_confidence', 5, 4)->nullable();
            $table->timestamp('scheduled_send_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['created_by_type', 'created_by_id']);
            $table->unique(['inbox_id', 'mail_folder', 'mail_provider', 'mail_provider_message_id'], 'support_messages_inbox_folder_provider_message_unique');
            $table->index(['inbox_id', 'mail_folder', 'mail_uid']);
        });

        $schema->create('support_message_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('support_messages')->cascadeOnUpdate()->cascadeOnDelete();
            $table->longText('text')->nullable();
            $table->longText('html')->nullable();
            $table->longText('signature_text')->nullable();
            $table->longText('quoted_text')->nullable();
            $table->longText('full_text')->nullable();
            $table->longText('full_html')->nullable();
            $table->string('parser_version')->nullable();
            $table->timestamp('parsed_at')->nullable();
            $table->timestamps();

            $table->unique('message_id');
        });

        $schema->create('support_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->nullable()->constrained('support_messages')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('storage_disk')->nullable();
            $table->string('storage_path')->nullable();
            $table->string('filename')->nullable();
            $table->string('content_id')->nullable()->index();
            $table->string('mime_type')->nullable();
            $table->string('disposition')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('checksum')->nullable()->index();
            $table->boolean('is_inline')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        $schema->create('support_ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inbox_id')->nullable()->constrained('support_inboxes')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained('support_tickets')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained('support_messages')->cascadeOnUpdate()->nullOnDelete();
            $table->string('type')->nullable()->index();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('properties')->nullable();
            $table->timestamp('occurred_at')->nullable()->index();
            $table->timestamps();

            $table->index(['actor_type', 'actor_id']);
        });

        $schema->create('support_embeddings', function (Blueprint $table) use ($isPostgres) {
            $table->id();
            $table->foreignId('ticket_id')->nullable()->constrained('support_tickets')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained('support_messages')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('chunk_type')->nullable()->index();
            $table->string('content_hash', 64)->nullable()->index();
            $table->string('embedding_provider')->nullable()->index();
            $table->string('embedding_model')->nullable()->index();
            $table->unsignedSmallInteger('embedding_dimensions')->nullable();
            $table->longText('content')->nullable();
            if ($isPostgres) {
                $table->vector('embedding', dimensions: 1536)->nullable()->index();
            } else {
                // Similarity search requires Postgres with pgvector; other drivers
                // store embeddings as plain JSON so the rest of the package works.
                $table->json('embedding')->nullable();
            }
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'chunk_type', 'embedding_provider', 'embedding_model'], 'support_embeddings_ticket_chunk_provider_model_unique');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->dropIfExists('support_embeddings');
        $schema->dropIfExists('support_ticket_events');
        $schema->dropIfExists('support_attachments');
        $schema->dropIfExists('support_message_contents');
        $schema->dropIfExists('support_messages');
        $schema->dropIfExists('support_tickets');
        $schema->dropIfExists('support_inboxes');
    }
};
