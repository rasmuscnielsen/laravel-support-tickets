<?php

use Rasmuscnielsen\LaravelSupportTickets\ValueObjects\TicketReplySignature;

it('knows when an html signature variant is available', function (?string $html, bool $expected) {
    expect(new TicketReplySignature('Regards', $html))->hasHtml()->toBe($expected);
})->with([
    'missing' => [null, false],
    'blank' => ['', false],
    'html' => ['<p>Regards</p>', true],
]);
