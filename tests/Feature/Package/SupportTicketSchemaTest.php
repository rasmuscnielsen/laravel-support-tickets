<?php

use Illuminate\Support\Facades\Schema;

it('creates the support ticket package tables', function () {
    $schema = Schema::connection(config('support-tickets.database_connection'));

    expect($schema->hasTable('support_inboxes'))->toBeTrue()
        ->and($schema->hasTable('support_tickets'))->toBeTrue()
        ->and($schema->hasTable('support_messages'))->toBeTrue()
        ->and($schema->hasTable('support_message_contents'))->toBeTrue()
        ->and($schema->hasTable('support_attachments'))->toBeTrue()
        ->and($schema->hasTable('support_ticket_events'))->toBeTrue()
        ->and($schema->hasTable('support_embeddings'))->toBeTrue();

    expect($schema->hasColumns('support_inboxes', [
        'name',
        'profile',
        'enabled',
        'sync_cursor',
        'last_synced_at',
    ]))->toBeTrue();
});

it('stores email threading and parsing state as first class data', function () {
    $schema = Schema::connection(config('support-tickets.database_connection'));

    expect($schema->hasColumns('support_messages', [
        'inbox_id',
        'ticket_id',
        'parent_id',
        'direction',
        'type',
        'status',
        'parse_status',
        'subject',
        'created_by_type',
        'created_by_id',
        'mail_from',
        'mail_to',
        'mail_cc',
        'mail_bcc',
        'mail_reply_to',
        'mail_message_id',
        'mail_in_reply_to_message_id',
        'mail_references',
        'mail_raw_mime',
        'mail_provider',
        'mail_provider_message_id',
        'mail_folder',
        'mail_uid',
        'thread_key',
        'thread_confidence',
        'scheduled_send_at',
        'sent_at',
        'received_at',
    ]))->toBeTrue()
        ->and($schema->hasColumns('support_message_contents', [
            'message_id',
            'text',
            'html',
            'signature_text',
            'quoted_text',
            'full_text',
            'full_html',
            'parser_version',
            'parsed_at',
        ]))->toBeTrue();
});

it('does not create obsolete draft and mailbox-era support schema', function () {
    $schema = Schema::connection(config('support-tickets.database_connection'));

    expect($schema->hasTable('support_drafts'))->toBeFalse()
        ->and($schema->hasTable('support_mailboxes'))->toBeFalse();

    foreach ([
        'mailbox_id',
        'from',
        'to',
        'cc',
        'bcc',
        'reply_to',
        'message_id',
        'in_reply_to_message_id',
        'references',
        'raw_headers',
        'raw_mime',
        'provider_message_id',
        'mailbox_folder',
        'mailbox_uid',
    ] as $column) {
        expect($schema->hasColumn('support_messages', $column))->toBeFalse();
    }

    foreach ([
        'reply_text',
        'parser_meta',
    ] as $column) {
        expect($schema->hasColumn('support_message_contents', $column))->toBeFalse();
    }

    expect($schema->hasColumn('support_attachments', 'draft_id'))->toBeFalse()
        ->and($schema->hasColumn('support_ticket_events', 'draft_id'))->toBeFalse();
});

it('stores event references as package data', function () {
    $schema = Schema::connection(config('support-tickets.database_connection'));

    expect($schema->hasColumns('support_ticket_events', [
        'inbox_id',
        'message_id',
        'actor_type',
        'actor_id',
        'properties',
    ]))->toBeTrue()
        ->and($schema->hasColumns('support_tickets', [
            'summary',
            'triage_summary',
            'triage_meta',
            'triaged_at',
        ]))->toBeFalse()
        ->and($schema->hasColumns('support_message_contents', [
            'signature_html',
            'quoted_html',
        ]))->toBeFalse()
        ->and($schema->hasColumn('support_tickets', 'needs_response'))->toBeFalse();
});

it('stores message attachment references as package data', function () {
    $schema = Schema::connection(config('support-tickets.database_connection'));

    expect($schema->hasColumns('support_attachments', [
        'message_id',
        'storage_disk',
        'storage_path',
        'filename',
        'mime_type',
        'is_inline',
    ]))->toBeTrue();
});
