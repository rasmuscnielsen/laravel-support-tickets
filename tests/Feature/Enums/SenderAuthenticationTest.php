<?php

use Rasmuscnielsen\LaravelSupportTickets\Enums\SenderAuthentication;

function rawMimeWithHeaders(string ...$headers): string
{
    return implode("\r\n", [...$headers, 'From: Anna <anna@gmail.com>', 'Subject: Hello', '', 'Authentication-Results: mx.google.com; dmarc=pass header.from=gmail.com']);
}

it('reads the verdict from the topmost Google Authentication-Results header', function (string $results, SenderAuthentication $expected) {
    $raw = rawMimeWithHeaders('Delivered-To: team@example.com', "Authentication-Results: mx.google.com;\r\n       {$results}");

    expect(SenderAuthentication::fromRawMime($raw, 'anna@gmail.com'))->toBe($expected);
})->with([
    'dmarc pass' => ['dkim=pass header.i=@gmail.com header.s=20230601; spf=pass smtp.mailfrom=anna@gmail.com; dmarc=pass (p=NONE sp=QUARANTINE dis=NONE) header.from=gmail.com', SenderAuthentication::Pass],
    'dmarc fail with p=none' => ['spf=softfail smtp.mailfrom=anna@gmail.com; dmarc=fail (p=NONE sp=QUARANTINE dis=NONE) header.from=gmail.com', SenderAuthentication::Fail],
    'no dmarc record, aligned dkim' => ['dkim=pass header.i=@mail.gmail.com header.s=x', SenderAuthentication::Pass],
    'no dmarc record, aligned spf' => ['spf=pass smtp.mailfrom=bounce@gmail.com', SenderAuthentication::Pass],
    'dkim and spf pass for the attacker domain only' => ['dkim=pass header.i=@evil.example header.s=x; spf=pass smtp.mailfrom=evil.example; dmarc=fail header.from=gmail.com', SenderAuthentication::Fail],
    'lookalike domain' => ['dkim=pass header.i=@notgmail.com', SenderAuthentication::Fail],
    'nothing passed' => ['spf=none smtp.mailfrom=gmail.com', SenderAuthentication::Fail],
    'forged verdict inside a quoted local part' => ['dkim=pass header.i=@evil.example; spf=pass smtp.mailfrom="x; dmarc=pass header.from=gmail.com; x"@evil.example; dmarc=fail header.from=gmail.com', SenderAuthentication::Fail],
    'aligned spf with a quoted local part' => ['spf=pass smtp.mailfrom="anna; (work)"@gmail.com; dmarc=fail header.from=gmail.com', SenderAuthentication::Pass],
    'forged verdict inside a nested comment' => ['dmarc=fail (p=NONE (x); dmarc=pass header.from=gmail.com) header.from=gmail.com', SenderAuthentication::Fail],
    'unterminated quoted string' => ['spf=pass smtp.mailfrom="x@evil.example; dmarc=pass header.from=gmail.com', SenderAuthentication::Fail],
]);

it('ignores Authentication-Results headers the sender wrote below Google\'s', function () {
    $raw = rawMimeWithHeaders(
        'Authentication-Results: mx.google.com; spf=fail smtp.mailfrom=gmail.com; dmarc=fail header.from=gmail.com',
        'Authentication-Results: mx.google.com; dmarc=pass header.from=gmail.com',
    );

    expect(SenderAuthentication::fromRawMime($raw, 'anna@gmail.com'))->toBe(SenderAuthentication::Fail);
});

it('is unknown when Google did not check the message', function (?string $raw) {
    expect(SenderAuthentication::fromRawMime($raw, 'anna@gmail.com'))->toBe(SenderAuthentication::Unknown);
})->with([
    'no raw mime' => [null],
    'no header (sent from within the workspace)' => [rawMimeWithHeaders('Received: by 2002:a05:6000::1 with SMTP id x')],
    'topmost header from another server' => [rawMimeWithHeaders('Authentication-Results: evil.example; dmarc=pass header.from=gmail.com')],
    'malformed header from another server' => [rawMimeWithHeaders('Authentication-Results: mx.example.net; spf=pass smtp.mailfrom="x@gmail.com')],
]);

it('trusts the receiving servers configured for the application', function () {
    config()->set('support-tickets.sender_authentication.trusted_servers', ['MX.Example.Net']);
    $raw = rawMimeWithHeaders('Authentication-Results: mx.example.net; spf=fail smtp.mailfrom=gmail.com; dmarc=fail header.from=gmail.com');

    expect(SenderAuthentication::fromRawMime($raw, 'anna@gmail.com'))->toBe(SenderAuthentication::Fail)
        ->and(SenderAuthentication::fromRawMime(rawMimeWithHeaders('Authentication-Results: mx.google.com; dmarc=fail header.from=gmail.com'), 'anna@gmail.com'))->toBe(SenderAuthentication::Unknown);
});
