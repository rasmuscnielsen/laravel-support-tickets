<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\ConvertPlainTextToEditorHtml;

it('converts blank plain text lines into editor spacer paragraphs', function () {
    $text = implode("\n", [
        'Hi Jane',
        '',
        'Thanks a lot for your message and for making us aware of the mistake.',
        '',
        'We will make sure to look into it.',
        '',
        "Y'all have a lovely day",
    ]);

    expect(app(ConvertPlainTextToEditorHtml::class)->handle($text))->toBe(
        '<p>Hi Jane</p><p></p><p>Thanks a lot for your message and for making us aware of the mistake.</p><p></p><p>We will make sure to look into it.</p><p></p><p>Y&#039;all have a lovely day</p>'
    );
});

it('keeps single line breaks inside editor paragraphs', function () {
    expect(app(ConvertPlainTextToEditorHtml::class)->handle("First line\nSecond line\n\nThird line"))
        ->toBe('<p>First line<br>Second line</p><p></p><p>Third line</p>');
});
