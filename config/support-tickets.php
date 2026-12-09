<?php

use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageType;
use Rasmuscnielsen\LaravelSupportTickets\Enums\TicketEventType;
use Rasmuscnielsen\LaravelSupportTickets\Events\InboundMessageReceived;
use Rasmuscnielsen\LaravelSupportTickets\Events\OutboundMessageSent;
use Rasmuscnielsen\LaravelSupportTickets\Listeners\VectorizeLifecycleMessage;
use Rasmuscnielsen\LaravelSupportTickets\Support\BasicContentRedactor;
use Rasmuscnielsen\LaravelSupportTickets\Support\NullTicketReplySignatureResolver;

return [
    /*
     * The database connection the support ticket tables live on. Null
     * falls back to the app default. Any Laravel-supported driver works;
     * the vectorization feature additionally requires the connection to
     * be Postgres with the pgvector extension.
     */
    'database_connection' => env('SUPPORT_TICKETS_DB_CONNECTION'),

    /*
     * Package enums that may be swapped for application-defined ones.
     * A replacement for message_type must be a backed enum including
     * the 'Email' and 'Note' values the package's behavior relies on.
     * A replacement for ticket_event_type must include every case of
     * the package's TicketEventType.
     */
    'enums' => [
        'message_type' => MessageType::class,
        'ticket_event_type' => TicketEventType::class,
    ],

    /*
     * Mail claiming to come from an inbox's own sender address is treated
     * as inbound when the topmost Authentication-Results header, written
     * by one of these receiving servers (its authserv-id), reports that
     * nothing authenticated the From domain. Headers from any other
     * server are ignored, since senders can write their own.
     */
    'sender_authentication' => [
        'trusted_servers' => ['mx.google.com'],
    ],

    /*
     * Named bundles of sender identity, inbound IMAP settings, and
     * outbound mailer. Each Inbox row points at a profile via its
     * `profile` column. IMAP mailboxes are defined in config/imap.php
     * (directorytree/imapengine-laravel).
     */
    'profiles' => [
        'default' => [
            'sender' => [
                'address' => env('SUPPORT_TICKETS_SENDER_ADDRESS'),
                'name' => env('SUPPORT_TICKETS_SENDER_NAME'),
            ],
            'inbound' => [
                'driver' => 'imap',
                'imap_mailbox' => env('SUPPORT_TICKETS_INBOUND_IMAP_MAILBOX', 'default'),
                'folders' => [
                    'all' => env('SUPPORT_TICKETS_INBOUND_FOLDER_ALL', 'INBOX'),
                    'drafts' => env('SUPPORT_TICKETS_INBOUND_FOLDER_DRAFTS', 'Drafts'),
                ],
            ],
            'outbound' => [
                'driver' => 'mail',
                'mailer' => env('SUPPORT_TICKETS_OUTBOUND_MAILER'),
            ],
        ],
    ],

    /*
     * Storage and limits for message attachments, in both directions.
     */
    'attachments' => [
        'disk' => env('SUPPORT_TICKETS_ATTACHMENTS_DISK', 'local'),
        'max_bytes' => env('SUPPORT_TICKETS_ATTACHMENTS_MAX_BYTES', 5 * 1024 * 1024),
        'allowed_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
        ],
        'inbound_allowed_mime_types' => [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
            'text/plain',
            'text/csv',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ],
        'outbound_allowed_mime_types' => [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
            'text/plain',
            'text/csv',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ],
        'outbound_max_files' => env('SUPPORT_TICKETS_OUTBOUND_ATTACHMENTS_MAX_FILES', 5),
    ],

    /*
     * Composition of outgoing replies: the resolver that provides
     * per-agent signatures, and the date format of the quoted-parent
     * attribution line ("On {date}, {sender} wrote:").
     */
    'replies' => [
        'signature_resolver' => NullTicketReplySignatureResolver::class,
        'quote_attribution_date_format' => env('SUPPORT_TICKETS_QUOTE_ATTRIBUTION_DATE_FORMAT', 'd/m/Y H.i'),
    ],

    /*
     * Automatically close tickets that stay resolved, via the scheduled
     * support-tickets:tickets:close-resolved command.
     */
    'auto_close_resolved_tickets' => [
        'enabled' => env('SUPPORT_TICKETS_AUTO_CLOSE_RESOLVED_TICKETS_ENABLED', true),
        'after_days' => env('SUPPORT_TICKETS_AUTO_CLOSE_RESOLVED_TICKETS_AFTER_DAYS', 7),
    ],

    /*
     * Listeners wired to the package's lifecycle events at boot.
     */
    'listeners' => [
        InboundMessageReceived::class => [
            VectorizeLifecycleMessage::class,
        ],
        OutboundMessageSent::class => [
            VectorizeLifecycleMessage::class,
        ],
    ],

    /*
     * Embedding of ticket conversations for similarity search. Requires
     * Postgres with pgvector, and a provider configured in config/ai.php
     * (Laravel AI SDK). Content passes through the redactor before it is
     * embedded.
     */
    'vectorization' => [
        'enabled' => env('SUPPORT_TICKETS_VECTORIZATION_ENABLED', false),
        'provider' => env('SUPPORT_TICKETS_VECTORIZATION_PROVIDER'),
        'model' => env('SUPPORT_TICKETS_VECTORIZATION_MODEL'),
        'redactor' => BasicContentRedactor::class,
    ],
];
