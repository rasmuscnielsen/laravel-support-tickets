<?php

use Rasmuscnielsen\LaravelSupportTickets\Actions\BuildOutgoingDraftMessageContent;
use Rasmuscnielsen\LaravelSupportTickets\Actions\ConvertRichHtmlToText;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UpsertTicketDraft;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageDirection;
use Rasmuscnielsen\LaravelSupportTickets\ValueObjects\TicketReplySignature;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('injects signatures into plain text draft content', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, new TicketReplySignature(
        text: "Regards\nJohn",
        html: '<p>Regards</p><p><strong>John</strong></p>',
    ));

    expect($content->draftText)->toBe('Hello Jane')
        ->and($content->signatureText)->toBe("Regards\nJohn")
        ->and($content->sentText)->toBe("Hello Jane\n\nRegards\nJohn")
        ->and($content->sentHtml)
        ->toStartWith('<html aria-label="message body">')
        ->toContain('Hello Jane')
        ->toContain('<strong>John</strong>')
        ->not->toContain('body{margin:0;padding:0')
        ->not->toContain('support-message');
});

it('preserves leading line breaks in plain text signatures', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, new TicketReplySignature(
        text: "\nRegards\nJohn",
    ));

    expect($content->draftText)->toBe('Hello Jane')
        ->and($content->signatureText)->toBe("\nRegards\nJohn")
        ->and($content->sentText)->toBe("Hello Jane\n\n\nRegards\nJohn")
        ->and($content->sentHtml)
        ->toMatch('/Hello Jane.*<p style="margin:0;height:12px;line-height:12px">.*<\/p>.*Regards<br>\s*John/s');
});

it('injects rich html signatures before generated quotes', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'sent_at' => now()->setDate(2026, 5, 9)->setTime(10, 0),
    ]);
    $parent->content()->create([
        'text' => 'Original question',
        'full_text' => 'Original question',
        'html' => '<p>Original question</p>',
        'full_html' => '<!doctype html><html><head><title>Question</title></head><body><p>Original question</p></body></html>',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);
    $draft->content->forceFill(['html' => '<p>Hello Jane</p>', 'full_html' => '<p>Hello Jane</p>'])->save();

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, new TicketReplySignature(
        text: "Regards\nJohn",
        html: '<p>Regards</p><p><strong>John</strong></p>',
    ));

    expect($content->draftText)->toBe('Hello Jane')
        ->and($content->signatureText)->toBe("Regards\nJohn")
        ->and($content->quotedText)
        ->toContain(', Jane wrote:')
        ->toContain('> Original question')
        ->and($content->sentText)
        ->toContain("Hello Jane\n\nRegards\nJohn\n\nOn ")
        ->toContain(", Jane wrote:\n\n> Original question")
        ->and($content->draftHtml)
        ->toBe('<p>Hello Jane</p>')
        ->not->toContain('support-quoted-parent')
        ->and($content->sentHtml)
        ->toStartWith('<html aria-label="message body">')
        ->toContain('Hello Jane')
        ->toContain('<strong>John</strong>')
        ->toContain('data-support-quoted-parent="true"')
        ->toContain('@media (prefers-color-scheme: dark)');
});

it('translates generated quote attribution through package translations', function () {
    app()->setLocale('en');

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'sent_at' => now()->setDate(2026, 5, 9)->setTime(10, 0),
    ]);
    $parent->content()->create([
        'text' => 'Original question',
        'full_text' => 'Original question',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, null);

    expect($content->sentText)->toContain('On 09/05/2026 10.00, Jane wrote:')
        ->and($content->sentHtml)
        ->toContain('On 09/05/2026 10.00, Jane wrote:')
        ->toContain('Original question');
});

it('formats the quote attribution date using the configured format', function () {
    config()->set('support-tickets.replies.quote_attribution_date_format', 'M j, Y g:i a');

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
        'sent_at' => now()->setDate(2026, 5, 9)->setTime(10, 0),
    ]);
    $parent->content()->create([
        'text' => 'Original question',
        'full_text' => 'Original question',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, null);

    expect($content->sentText)->toContain('On May 9, 2026 10:00 am, Jane wrote:');
});

it('keeps draft text in generated html when a signature has no html variant', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, new TicketReplySignature("Regards\nJohn"));

    expect($content->sentHtml)
        ->toStartWith('<html aria-label="message body">')
        ->toContain('Hello Jane')
        ->toContain('Regards')
        ->toContain('John');
});

it('does not compose drafts from persisted full html', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Actual body', null);
    $draft->content->forceFill([
        'html' => null,
        'full_html' => '<p>Actual body</p><p>Generated signature</p><blockquote>Generated quote</blockquote>',
    ])->save();

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft->refresh()->load('content'), null);

    expect($content->draftHtml)->toBeNull()
        ->and($content->sentHtml)
        ->toContain('Actual body')
        ->not->toContain('Generated signature')
        ->not->toContain('Generated quote');
});

it('quotes inbound full html when body html is unavailable', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $parent->content()->create([
        'full_html' => '<p>Full provider body</p><blockquote>Older thread</blockquote>',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, null);

    expect($content->quotedText)->toBeNull()
        ->and($content->sentHtml)
        ->toContain('Full provider body')
        ->toContain('Older thread')
        ->and($content->sentText)->toBe('Hello Jane');
});

it('quotes only parent full html and full text without falling back to body html or text', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $parent->content()->create([
        'text' => 'Body-only customer question',
        'html' => '<p>Body-only customer question</p>',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, null);

    expect($content->sentHtml)
        ->toContain('Hello Jane')
        ->not->toContain('Body-only customer question')
        ->and($content->sentText)
        ->toBe('Hello Jane');
});

it('builds rich draft html with a generated quote and readable plain text body', function () {
    $html = <<<'HTML'
        <p></p><p><br></p><p>Hello</p><p></p>
        <p>Here is <strong>bold</strong> text. And here is <u>underlined.</u></p>
        <p></p><p>Then a list</p><p></p>
        <ul><li><p>Point 1</p></li><li><p>Point 2</p></li></ul>
        <p></p><blockquote><p>How do I order?</p></blockquote>
        <p></p><p>Have a nice day</p><p><br></p><p>Regards</p><p>John</p><p></p><p><br></p>
        HTML;

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $parent->content()->create([
        'text' => 'Original question',
        'full_text' => 'Original question',
        'html' => '<p>Original question</p>',
        'full_html' => '<!doctype html><html><body><p>Original question</p></body></html>',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle(
        $ticket,
        $parent,
        app(ConvertRichHtmlToText::class)->handle($html),
        $html
    );
    $draft->content->forceFill(['html' => $html, 'full_html' => $html])->save();

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, null);

    expect($content->sentText)
        ->toContain("Hello\n\nHere is")
        ->toContain('- Point 1')
        ->toContain('> How do I order?')
        ->toContain('Have a nice day')
        ->toContain("Regards\nJohn")
        ->toContain("John\n\nOn ")
        ->toContain(", Jane wrote:\n\n> Original question")
        ->not->toContain("Regards\n\nJohn")
        ->not->toContain('HelloHere is')
        ->and($content->sentHtml)
        ->toStartWith('<html aria-label="message body">')
        ->toContain('<ul')
        ->toMatch('/John.*<p style="margin:0;height:12px;line-height:12px">.*<\/p>.*<blockquote/s')
        ->toContain('data-support-quoted-parent="true"')
        ->toContain('class="support-quoted-parent"')
        ->toContain('data-support-quote-attribution="true"')
        ->toContain('class="support-quote-attribution"')
        ->not->toContain('<html><body><p>Original question</p></body></html>')
        ->toMatch('/<blockquote[^>]*><p class="support-quote-attribution"[^>]*>On .*, Jane wrote:<\/p><p style="margin:0;height:12px;line-height:12px">.*<\/p><p style="margin:0;line-height:1.45">Original question<\/p><\/blockquote>/')
        ->toContain('Original question');
});

it('preserves intentional repeated blank lines while trimming around generated quotes', function () {
    $html = '<p></p><p>Hello</p><p></p><p></p><p></p><p>After extra space</p><p></p><p></p>';

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $parent->content()->create([
        'text' => 'Original question',
        'full_text' => 'Original question',
        'html' => '<p>Original question</p>',
        'full_html' => '<!doctype html><html><body><p>Original question</p></body></html>',
    ]);
    $draft = app(UpsertTicketDraft::class)->handle(
        $ticket,
        $parent,
        app(ConvertRichHtmlToText::class)->handle($html),
        $html
    );
    $draft->content->forceFill(['html' => $html, 'full_html' => $html])->save();

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($draft, null);

    expect($content->sentText)
        ->toContain("Hello\n\n\n\nAfter extra space")
        ->toContain("After extra space\n\nOn ")
        ->not->toContain("After extra space\n\n\nOn ")
        ->and($content->sentHtml)
        ->toStartWith('<html aria-label="message body">')
        ->toContain('Hello')
        ->toContain('After extra space')
        ->toMatch('/After extra space.*<p style="margin:0;height:12px;line-height:12px">.*<\/p>.*<blockquote/s');
});

it('quotes the previous full sent body with trail and intentional line breaks', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket, [
        'mail_message_id' => '<customer@example.com>',
        'mail_from' => [['address' => 'jane@example.com', 'name' => 'Jane']],
    ]);
    $parent->content()->create([
        'text' => "Original question\n\nWith spacing",
        'full_text' => "Original question\n\nWith spacing",
        'html' => '<p>Original question</p><p></p><p>With spacing</p>',
    ]);

    $firstHtml = '<p>First answer</p><p></p><p></p><p>After spacer</p>';
    $firstFullHtml = $firstHtml."\n<p></p>\n<p>Regards</p><p>John</p>\n<p></p>\n".'<blockquote type="cite" class="support-quoted-parent" data-support-quoted-parent="true"><p class="support-quote-attribution" data-support-quote-attribution="true">On 09/05/2026 10.00, Jane wrote:</p><p></p><p>Original question</p><p></p><p>With spacing</p></blockquote>';
    $firstReply = SupportTickets::message($ticket, [
        'parent_id' => $parent->id,
        'direction' => MessageDirection::Outbound,
        'mail_message_id' => '<first-reply@example.com>',
        'mail_from' => [['address' => 'support@example.com']],
        'mail_to' => $parent->mail_from,
    ]);
    $firstReply->content()->create([
        'text' => "First answer\n\n\nAfter spacer",
        'html' => $firstHtml,
        'signature_text' => "Regards\nJohn",
        'full_text' => "First answer\n\n\nAfter spacer\n\nRegards\nJohn\n\nOn 09/05/2026 10.00, Jane wrote:\n\n> Original question\n> \n> With spacing",
        'full_html' => $firstFullHtml,
    ]);
    $firstReply = $firstReply->refresh()->load('content');

    $secondDraft = app(UpsertTicketDraft::class)->handle($ticket, $firstReply, 'Second answer', null, [
        'mail_to' => $parent->mail_from,
    ]);

    $content = app(BuildOutgoingDraftMessageContent::class)->handle($secondDraft, null);

    expect($content->sentHtml)
        ->toContain('Second answer')
        ->toContain('First answer')
        ->toContain('After spacer')
        ->toContain('Regards')
        ->toContain('John')
        ->toContain('Original question')
        ->toContain('With spacing')
        ->toMatch('/First answer.*After spacer.*Regards.*John/s')
        ->and(substr_count((string) $content->sentHtml, '<p class="support-quote-attribution"'))->toBe(2);

    expect($content->sentText)
        ->toContain("Second answer\n\nOn ")
        ->toContain("> First answer\n> \n> \n> After spacer\n> \n> Regards\n> John")
        ->toContain('> > Original question')
        ->toContain('> > With spacing');
});
