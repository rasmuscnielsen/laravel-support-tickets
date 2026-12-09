<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Support;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\Part\AddressPart;

class MailAddresses
{
    /**
     * Some senders encode the whole mailbox as RFC 2047 words, e.g. =?UTF-8?Q?"Name"_<a@b.test>?=, which the
     * parser returns as the address. Only a lone valid mailbox is recovered; anything else is kept as-is.
     *
     * @param  array{address?: ?string, name?: ?string}  $address
     * @return array{address?: ?string, name?: ?string}
     */
    public static function repair(array $address): array
    {
        $value = trim((string) ($address['address'] ?? ''));
        $decoded = preg_match('/^(=\?[^?\s]+\?[bq]\?[^?\s]*\?=\s*)+$/i', $value) === 1
            ? trim((string) @iconv_mime_decode($value, 0, 'UTF-8'))
            : '';

        if ($decoded === '' || str_contains($decoded, '=?')) {
            return $address;
        }

        $email = preg_match('/^[^<>]*<([^<>]+)>$/', $decoded, $match) === 1 ? $match[1] : $decoded;
        $parts = (new AddressHeader('From', $decoded))->getParts();

        if (count($parts) !== 1 || ! $parts[0] instanceof AddressPart || $parts[0]->getEmail() !== $email || ! self::valid($email)) {
            return $address;
        }

        return [
            'address' => $parts[0]->getEmail(),
            'name' => filled($address['name'] ?? null) ? $address['name'] : ($parts[0]->getName() ?: null),
        ];
    }

    protected static function valid(string $email): bool
    {
        try {
            new Address($email);

            return true;
        } catch (RfcComplianceException) {
            return false;
        }
    }
}
