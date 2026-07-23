<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Jobs;

use DirectoryTree\ImapEngine\Address;
use DirectoryTree\ImapEngine\Connection\ImapQueryBuilder;
use DirectoryTree\ImapEngine\Laravel\Facades\Imap;
use DirectoryTree\ImapEngine\MessageInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Rasmuscnielsen\LaravelSupportTickets\Models\Inbox;
use Rasmuscnielsen\LaravelSupportTickets\Support\InboxConfiguration;
use Rasmuscnielsen\LaravelSupportTickets\Workflows\ReceiveInboundMessage;

class SyncInboxMessages implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Inbox $inbox
    ) {}

    public function handle(ReceiveInboundMessage $receiveInboundMessage): void
    {
        $configuration = InboxConfiguration::for($this->inbox);
        $folder = $configuration->folder('all', 'INBOX');

        $query = Imap::mailbox($configuration->imapMailbox())
            ->folders()
            ->findOrFail($folder)
            ->messages()
            ->withHeaders()
            ->withFlags()
            ->withBody();

        if ($this->inbox->sync_cursor && ctype_digit((string) $this->inbox->sync_cursor)) {
            $query->uid(((int) $this->inbox->sync_cursor) + 1, INF);
        } else {
            $query->since($this->inbox->last_synced_at ?? now()->subMonth());
        }

        $addresses = $this->inbox->senderAddresses();

        if ($addresses !== []) {
            $query->where(function (ImapQueryBuilder $query) use ($addresses) {
                foreach ($addresses as $address) {
                    $query->orWhere('to', $address)->orWhere('from', $address);
                }
            });
        }

        $messages = $query->get();

        $lastUid = $this->inbox->sync_cursor;

        foreach ($messages as $message) {
            if ($this->shouldSkipMessage($message, $folder)) {
                $lastUid = max((int) $lastUid, $message->uid());

                continue;
            }

            $receiveInboundMessage->handle($this->inbox, $this->payloadFrom($message, $folder));
            $lastUid = max((int) $lastUid, $message->uid());
        }

        $this->inbox->forceFill([
            'sync_cursor' => $lastUid ? (string) $lastUid : $this->inbox->sync_cursor,
            'last_synced_at' => now(),
        ])->save();
    }

    protected function payloadFrom(MessageInterface $message, string $folder): array
    {
        return [
            'mail_message_id' => $message->messageId(),
            'mail_in_reply_to_message_id' => $message->inReplyTo()[0] ?? null,
            'mail_references' => $message->header('References')?->getRawValue(),
            'subject' => $message->subject(),
            'mail_from' => $this->addresses($message->from()),
            'mail_to' => $this->addresses($message->to()),
            'mail_cc' => $this->addresses($message->cc()),
            'mail_bcc' => $this->addresses($message->bcc()),
            'text' => $message->text(),
            'html' => $message->html(),
            'mail_raw_mime' => (string) $message,
            'sent_at' => $message->date()?->utc(),
            'received_at' => $message->date()?->utc(),
            'mail_provider' => 'imap',
            'mail_provider_message_id' => $message->uid(),
            'mail_folder' => $folder,
            'mail_uid' => $message->uid(),
        ];
    }

    protected function shouldSkipMessage(MessageInterface $message, string $folder): bool
    {
        if (method_exists($message, 'isDraft') && $message->isDraft()) {
            return true;
        }

        $draftsFolder = InboxConfiguration::for($this->inbox)->folder('drafts', 'Drafts');

        if ($folder === $draftsFolder) {
            return true;
        }

        return $message->header('X-Uniform-Type-Identifier')?->getRawValue() === 'com.apple.mail-draft';
    }

    protected function addresses(array|Address|null $addresses): array
    {
        return Collection::wrap($addresses)
            ->map(fn (Address $address) => [
                'address' => $address->email(),
                'name' => $address->name(),
            ])
            ->values()
            ->all();
    }
}
