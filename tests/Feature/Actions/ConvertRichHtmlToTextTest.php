<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\ConvertRichHtmlToText;

it('converts rich reply html to a plain text alternative', function () {
    $html = <<<'HTML'
        <p></p><p><br></p><p>Hello</p><p></p>
        <p>Here is <strong>bold</strong> text. And here is <u>underlined.</u></p>
        <p></p><p>Then a list</p><p></p>
        <ul><li><p>Point 1</p></li><li><p>Point 2</p></li></ul>
        <p></p><blockquote><p>How do I order?</p></blockquote>
        <p></p><p>Have a nice day</p><p><br></p><p>Regards</p><p>John</p><p></p><p><br></p>
        HTML;

    expect(app(ConvertRichHtmlToText::class)->handle($html))->toBe(implode("\n", [
        'Hello',
        '',
        'Here is bold text. And here is underlined.',
        '',
        'Then a list',
        '',
        '- Point 1',
        '- Point 2',
        '',
        '> How do I order?',
        '',
        'Have a nice day',
        '',
        'Regards',
        'John',
    ]));
});

it('preserves intentional repeated blank lines', function () {
    expect(app(ConvertRichHtmlToText::class)->handle('<p>Line 1<br><br><br>Line 2</p>'))
        ->toBe("Line 1\n\n\nLine 2");
});

it('converts nested blockquotes into quoted text lines', function () {
    expect(app(ConvertRichHtmlToText::class)->handle('<blockquote><p>On 09/05/2026, Jane wrote:</p><p></p><p>Hello</p><blockquote><p>Nested trail</p></blockquote></blockquote>'))
        ->toBe("> On 09/05/2026, Jane wrote:\n> \n> Hello\n> > Nested trail");
});

it('keeps compact signature paragraphs together', function () {
    expect(app(ConvertRichHtmlToText::class)->handle('<p>Regards</p><p>John</p><p>Example Support</p><p>VAT 12345678</p>'))
        ->toBe("Regards\nJohn\nExample Support\nVAT 12345678");
});
