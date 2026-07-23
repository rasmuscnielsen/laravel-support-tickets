<?php

use Rasmuscnielsen\LaravelSupportTickets\Support\BasicContentRedactor;

it('redacts email addresses and phone numbers from support content', function () {
    $content = 'Contact Jane at jane@example.com, John at rasmus+support@example.co.uk, or +45 12 34 56 78.';

    expect(app(BasicContentRedactor::class)->redact($content))
        ->toBe('Contact Jane at [redacted-email], John at [redacted-email], or [redacted-phone].');
});

it('leaves unrelated order and reference numbers readable', function () {
    $content = 'Order 12345 has tracking number ABC-123-XYZ.';

    expect(app(BasicContentRedactor::class)->redact($content))->toBe($content);
});
