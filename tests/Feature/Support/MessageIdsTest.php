<?php

use Rasmuscnielsen\LaravelSupportTickets\Support\MessageIds;

it('normalizes message ids to angle bracket form', function () {
    expect(MessageIds::normalize(' message@example.com '))->toBe('<message@example.com>')
        ->and(MessageIds::normalize('<message@example.com>'))->toBe('<message@example.com>')
        ->and(MessageIds::normalize(null))->toBeNull()
        ->and(MessageIds::normalize(''))->toBeNull();
});

it('returns canonical and bare message id variants', function () {
    expect(MessageIds::variants('message@example.com'))->toBe([
        '<message@example.com>',
        'message@example.com',
    ]);
});

it('normalizes references from strings and arrays', function () {
    expect(MessageIds::references(' <first@example.com> second@example.com second@example.com '))->toBe([
        '<first@example.com>',
        '<second@example.com>',
    ])
        ->and(MessageIds::references(['first@example.com', '<second@example.com>']))->toBe([
            '<first@example.com>',
            '<second@example.com>',
        ]);
});
