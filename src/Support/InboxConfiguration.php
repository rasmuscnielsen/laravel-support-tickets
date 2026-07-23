<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Support;

use Rasmuscnielsen\LaravelSupportTickets\Models\Inbox;

class InboxConfiguration
{
    public function __construct(
        protected ?Inbox $inbox = null,
    ) {}

    public static function for(?Inbox $inbox): self
    {
        return new self($inbox);
    }

    public static function default(): self
    {
        return new self;
    }

    public function sender(): array
    {
        return $this->profile()['sender'] ?? [];
    }

    public function senderAddresses(): array
    {
        return collect([$this->sender()['address'] ?? null])
            ->filter()
            ->map(fn (string $address) => mb_strtolower($address))
            ->values()
            ->all();
    }

    public function inbound(): array
    {
        return $this->profile()['inbound'] ?? [];
    }

    public function outbound(): array
    {
        return $this->profile()['outbound'] ?? [];
    }

    public function imapMailbox(): string
    {
        return (string) ($this->inbound()['imap_mailbox'] ?? 'default');
    }

    public function folder(string $name, string $default): string
    {
        return (string) data_get($this->inbound(), "folders.{$name}", $default);
    }

    public function mailer(): ?string
    {
        $outbound = $this->outbound();

        return filled($outbound['mailer'] ?? null) ? (string) $outbound['mailer'] : null;
    }

    protected function profile(): array
    {
        return config('support-tickets.profiles.'.$this->profileName(), []);
    }

    protected function profileName(): string
    {
        return filled($this->inbox?->profile) ? (string) $this->inbox->profile : 'default';
    }
}
