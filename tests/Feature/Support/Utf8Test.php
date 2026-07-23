<?php

use Rasmuscnielsen\LaravelSupportTickets\Support\Utf8;

it('removes null bytes and scrubs invalid utf8 strings', function () {
    $scrubbed = Utf8::scrub("Hello\0 K\xe6rlig");

    expect($scrubbed)->not->toContain("\0")
        ->and(mb_check_encoding($scrubbed, 'UTF-8'))->toBeTrue();
});

it('scrubs nested arrays while preserving non-string values', function () {
    $scrubbed = Utf8::scrub([
        'subject' => "K\xe6rlig hilsen",
        'meta' => [
            'count' => 2,
            'enabled' => true,
        ],
    ]);

    expect(mb_check_encoding($scrubbed['subject'], 'UTF-8'))->toBeTrue()
        ->and($scrubbed['meta'])->toBe([
            'count' => 2,
            'enabled' => true,
        ]);
});
