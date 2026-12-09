<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Enums;

use Illuminate\Support\Str;

/**
 * Whether a trusted receiving mail server could authenticate the From address of a received email,
 * as reported in the Authentication-Results header (RFC 8601) it prepends.
 */
enum SenderAuthentication: string
{
    /** DMARC passed, or DKIM/SPF passed for a domain aligned with the From address. */
    case Pass = 'Pass';

    /** The trusted server checked the message and nothing authenticated the From domain: it may be spoofed. */
    case Fail = 'Fail';

    /** No trusted server checked the message, e.g. mail sent internally or stored without raw MIME. */
    case Unknown = 'Unknown';

    public static function fromRawMime(?string $rawMime, ?string $fromAddress): self
    {
        $fromDomain = mb_strtolower((string) Str::afterLast((string) $fromAddress, '@'));
        $header = self::topmostAuthenticationResults((string) $rawMime);

        if ($header === null || $fromDomain === '') {
            return self::Unknown;
        }

        $segments = self::segments($header);

        // Only the topmost header can come from the receiving server: it prepends its own above any the sender wrote.
        if (! self::trusted($segments === null ? Str::before($header, ';') : array_shift($segments))) {
            return self::Unknown;
        }

        // A trusted header we cannot parse may hide a forged verdict, so it never authenticates the sender.
        if ($segments === null) {
            return self::Fail;
        }

        foreach ($segments as $segment) {
            if (preg_match('/^\s*(dmarc|dkim|spf)\s*=\s*([a-z]+)/i', $segment, $match) !== 1 || mb_strtolower($match[2]) !== 'pass') {
                continue;
            }

            $property = ['dmarc' => ['header.from'], 'dkim' => ['header.d', 'header.i'], 'spf' => ['smtp.mailfrom']][mb_strtolower($match[1])];

            foreach (self::properties($segment) as [$name, $value]) {
                if (in_array($name, $property, true) && self::aligned(self::domain($value), $fromDomain)) {
                    return self::Pass;
                }
            }
        }

        return self::Fail;
    }

    private static function trusted(string $authservId): bool
    {
        return in_array(mb_strtolower(trim($authservId)), array_map('mb_strtolower', config('support-tickets.sender_authentication.trusted_servers', [])), true);
    }

    private static function topmostAuthenticationResults(string $rawMime): ?string
    {
        $headers = preg_split('/\r?\n\r?\n/', $rawMime, 2)[0] ?? '';
        $headers = preg_replace('/\r?\n[ \t]+/', ' ', $headers) ?? '';

        return preg_match('/^Authentication-Results:(.*)$/mi', $headers, $match) === 1 ? $match[1] : null;
    }

    /**
     * Splits the header into its ";"-separated parts (RFC 8601), dropping comments. Semicolons and
     * parentheses inside quoted strings, such as a quoted SMTP local part, are data, not structure.
     *
     * @return list<string>|null null when a quoted string or comment is never closed
     */
    private static function segments(string $header): ?array
    {
        $segments = [];
        $current = '';
        $quoted = false;
        $commentDepth = 0;

        for ($i = 0, $length = strlen($header); $i < $length; $i++) {
            $char = $header[$i];

            if ($char === '\\' && ($quoted || $commentDepth > 0)) {
                $current .= $commentDepth > 0 ? '' : $char.($header[$i + 1] ?? '');
                $i++;
            } elseif ($commentDepth > 0) {
                $commentDepth += match ($char) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            } elseif ($quoted) {
                $current .= $char;
                $quoted = $char !== '"';
            } elseif ($char === '(') {
                $commentDepth = 1;
                $current .= ' ';
            } elseif ($char === ';') {
                $segments[] = $current;
                $current = '';
            } else {
                $current .= $char;
                $quoted = $char === '"';
            }
        }

        if ($quoted || $commentDepth > 0) {
            return null;
        }

        $segments[] = $current;

        return $segments;
    }

    /**
     * @return list<array{string, string}> lower-cased "ptype.property" names with their raw values
     */
    private static function properties(string $segment): array
    {
        // Quoted strings are matched (and skipped) on their own, so a property can never start inside one.
        preg_match_all('/"(?:[^"\\\\]|\\\\.)*"|\b([a-z]+\.[a-z-]+)\s*=\s*((?:"(?:[^"\\\\]|\\\\.)*"|[^\s"])+)/i', $segment, $matches, PREG_SET_ORDER);

        return array_values(array_map(
            fn (array $match): array => [mb_strtolower($match[1]), $match[2]],
            array_filter($matches, fn (array $match): bool => ($match[1] ?? '') !== ''),
        ));
    }

    private static function domain(string $value): string
    {
        // A wholly quoted value is a quoted domain; otherwise the domain follows the last unquoted "@".
        if (preg_match('/^"((?:[^"\\\\]|\\\\.)*)"$/', $value, $match) === 1) {
            $value = stripslashes($match[1]);
        } else {
            $value = preg_replace('/"(?:[^"\\\\]|\\\\.)*"/', '', $value) ?? '';
        }

        $domain = mb_strtolower(Str::afterLast($value, '@'));

        return preg_match('/^[a-z0-9.-]+$/', $domain) === 1 ? $domain : '';
    }

    private static function aligned(string $domain, string $fromDomain): bool
    {
        return $domain !== '' && ($domain === $fromDomain
            || str_ends_with($domain, '.'.$fromDomain)
            || str_ends_with($fromDomain, '.'.$domain));
    }
}
