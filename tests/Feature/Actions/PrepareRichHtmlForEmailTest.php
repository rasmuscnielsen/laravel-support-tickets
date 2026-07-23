<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\PrepareRichHtmlForEmail;
use Rasmuscnielsen\LaravelSupportTickets\Support\HtmlSanitizer;

it('prepares rich html for email clients without default paragraph gaps', function () {
    $html = app(PrepareRichHtmlForEmail::class)->handle(
        HtmlSanitizer::sanitize('<p>Regards</p><p>John</p><p><a href="https://example.com">Example Support</a></p><p>VAT 12345678</p><p></p><blockquote><p>How do I order?</p></blockquote>')
    );

    expect($html)
        ->toContain('<p style="margin:0;line-height:1.45">Regards</p>')
        ->toContain('<p style="margin:0;line-height:1.45">John</p>')
        ->toContain('height:12px;line-height:12px')
        ->toContain('<blockquote style="margin:0;border-left:3px solid #5856d6;padding-left:16px;color:#5856d6;font-size:inherit;line-height:1.45">');
});

it('adds quote styling and dark mode styles to generated support quotes', function () {
    $html = app(PrepareRichHtmlForEmail::class)->handle(HtmlSanitizer::sanitize(
        '<p>Hello</p><p></p><blockquote type="cite" class="support-quoted-parent" data-support-quoted-parent="true"><p class="support-quote-attribution" data-support-quote-attribution="true">On 09/05/2026, Jane wrote:</p><p></p><p>Original question</p><p><a href="https://example.com">Link</a></p></blockquote>'
    ));

    expect($html)
        ->toContain('@media (prefers-color-scheme: dark)')
        ->toContain('support-quoted-parent')
        ->toContain('border-left:3px solid #5856d6')
        ->toContain('color:#5856d6;font-size:inherit;line-height:1.45')
        ->toContain('style="color:inherit"');
});
