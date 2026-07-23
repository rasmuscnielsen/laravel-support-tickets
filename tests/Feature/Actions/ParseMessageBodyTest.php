<?php

use Illuminate\Support\Facades\Storage;
use Rasmuscnielsen\LaravelSupportTickets\Actions\ParseMessageBody;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

it('parses raw mime bodies and stores verified images and regular attachments', function () {
    Storage::fake('local');

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $message = SupportTickets::message($ticket, [
        'mail_raw_mime' => SupportTickets::rawEmailFixture('message-with-image-attachments.eml'),
    ]);

    $body = app(ParseMessageBody::class)->handle($message);

    expect($body->text)->toBe("Hello\n\nSee attachment.")
        ->and($body->full_text)->toContain('Hello')
        ->and($body->html)->toBeNull()
        ->and($message->attachments)->toHaveCount(2)
        ->and($message->attachments->pluck('filename')->all())->toBe(['receipt.png', 'order.txt'])
        ->and($message->attachments->first()->mime_type)->toBe('image/png')
        ->and($message->attachments->first()->checksum)->toBe(hash('sha256', $png))
        ->and($message->attachments->first()->meta['image_width'])->toBe(1)
        ->and($message->attachments->first()->meta['image_height'])->toBe(1);

    Storage::disk('local')->assertExists($message->attachments->first()->storage_path);
});

it('stores parsed inbound body semantics without trusting provider html as body html', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<semantic-body@example.com>',
        'mail_raw_mime' => implode("\r\n", [
            'From: Jane <jane@example.com>',
            'To: support@example.com',
            'Subject: Body semantics',
            'Content-Type: multipart/alternative; boundary="boundary"',
            '',
            '--boundary',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'Hello support',
            '',
            'Where is my order?',
            '',
            'Mvh Jane',
            '',
            'On 1 May 2026, Support wrote:',
            '> Earlier thread content',
            '--boundary',
            'Content-Type: text/html; charset=utf-8',
            '',
            '<div>Hello support</div><div>Where is my order?</div><blockquote>Earlier thread content</blockquote>',
            '--boundary--',
        ]),
    ]);

    $body = app(ParseMessageBody::class)->handle($message);

    expect($body->text)->toBe("Hello support\n\nWhere is my order?")
        ->and($body->signature_text)->toBe('Mvh Jane')
        ->and($body->quoted_text)->toBe("On 1 May 2026, Support wrote:\n> Earlier thread content")
        ->and($body->full_text)->toContain('Mvh Jane')
        ->and($body->full_text)->toContain('Earlier thread content')
        ->and($body->full_html)->toBe('<div>Hello support</div><div>Where is my order?</div><blockquote>Earlier thread content</blockquote>')
        ->and($body->html)->toBeNull();
});

it('does not overwrite existing trusted html while parsing provider html', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<existing-html@example.com>',
        'mail_raw_mime' => implode("\r\n", [
            'From: Jane <jane@example.com>',
            'To: support@example.com',
            'Subject: Existing HTML',
            'Content-Type: multipart/alternative; boundary="boundary"',
            '',
            '--boundary',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'New provider text',
            '--boundary',
            'Content-Type: text/html; charset=utf-8',
            '',
            '<p>Provider HTML</p>',
            '--boundary--',
        ]),
    ]);
    $message->content()->create([
        'html' => '<p>Trusted editor HTML</p>',
    ]);

    $body = app(ParseMessageBody::class)->handle($message);

    expect($body->html)->toBe('<p>Trusted editor HTML</p>')
        ->and($body->full_html)->toBe('<p>Provider HTML</p>');
});

it('stores parser hidden signatures without adding them to text or quoted text', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<hidden-signature@example.com>',
        'mail_raw_mime' => implode("\r\n", [
            'From: Jane <jane@example.com>',
            'To: support@example.com',
            'Subject: Hidden signature',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'Hello support',
            '',
            '-- ',
            'Jane',
            '',
            'On 1 May 2026, Support wrote:',
            '> Earlier thread content',
        ]),
    ]);

    $body = app(ParseMessageBody::class)->handle($message);

    expect($body->text)->toBe('Hello support')
        ->and($body->signature_text)->toBe("-- \nJane")
        ->and($body->quoted_text)->toBe("On 1 May 2026, Support wrote:\n> Earlier thread content")
        ->and($body->full_text)->toContain('-- ')
        ->and($body->full_text)->toContain('Jane');
});

it('stores regular inbound pdf attachments without image verification', function () {
    Storage::fake('local');

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<pdf-attachment@example.com>',
        'mail_raw_mime' => implode("\r\n", [
            'From: Jane <jane@example.com>',
            'To: support@example.com',
            'Subject: PDF',
            'Content-Type: multipart/mixed; boundary="boundary"',
            '',
            '--boundary',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'See attached FAQ.',
            '--boundary',
            'Content-Type: application/pdf; name="FAQ-til-forsendelse-med-dao_DA.pdf"',
            'Content-Disposition: attachment; filename="FAQ-til-forsendelse-med-dao_DA.pdf"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('%PDF-1.4 fake faq'),
            '--boundary--',
        ]),
    ]);

    app(ParseMessageBody::class)->handle($message);

    $attachment = $message->attachments()->first();

    expect($attachment->filename)->toBe('FAQ-til-forsendelse-med-dao_DA.pdf')
        ->and($attachment->mime_type)->toBe('application/pdf')
        ->and($attachment->is_inline)->toBeFalse()
        ->and($attachment->meta['image_width'])->toBeNull();

    Storage::disk('local')->assertExists($attachment->storage_path);
});

it('stores verified image attachments with generic content types', function () {
    Storage::fake('local');

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<generic-image@example.com>',
        'mail_raw_mime' => implode("\r\n", [
            'From: Jane <jane@example.com>',
            'To: support@example.com',
            'Subject: Generic image',
            'Content-Type: multipart/mixed; boundary="boundary"',
            '',
            '--boundary',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'See attached screenshot.',
            '--boundary',
            'Content-Type: application/octet-stream; name="receipt.png"',
            'Content-Disposition: attachment; filename="receipt.png"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode($png),
            '--boundary--',
        ]),
    ]);

    app(ParseMessageBody::class)->handle($message);

    $attachment = $message->attachments()->first();

    expect($attachment->filename)->toBe('receipt.png')
        ->and($attachment->mime_type)->toBe('image/png')
        ->and($attachment->checksum)->toBe(hash('sha256', $png))
        ->and($attachment->meta['declared_mime_type'])->toBe('application/octet-stream');
});

it('rejects regular attachments whose bytes do not match the declared type', function () {
    Storage::fake('local');

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<spoofed-pdf@example.com>',
        'mail_raw_mime' => implode("\r\n", [
            'From: Jane <jane@example.com>',
            'To: support@example.com',
            'Subject: Spoofed PDF',
            'Content-Type: multipart/mixed; boundary="boundary"',
            '',
            '--boundary',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'See attached FAQ.',
            '--boundary',
            'Content-Type: application/pdf; name="FAQ.pdf"',
            'Content-Disposition: attachment; filename="FAQ.pdf"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('<script>alert("not a pdf")</script>'),
            '--boundary--',
        ]),
    ]);

    app(ParseMessageBody::class)->handle($message);

    expect($message->attachments()->count())->toBe(0);
});

it('rejects regular attachments whose extension does not match the declared type', function () {
    Storage::fake('local');

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<mismatched-extension@example.com>',
        'mail_raw_mime' => implode("\r\n", [
            'From: Jane <jane@example.com>',
            'To: support@example.com',
            'Subject: Mismatched PDF',
            'Content-Type: multipart/mixed; boundary="boundary"',
            '',
            '--boundary',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'See attached FAQ.',
            '--boundary',
            'Content-Type: application/pdf; name="FAQ.txt"',
            'Content-Disposition: attachment; filename="FAQ.txt"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('%PDF-1.4 fake faq'),
            '--boundary--',
        ]),
    ]);

    app(ParseMessageBody::class)->handle($message);

    expect($message->attachments()->count())->toBe(0);
});

it('scrubs invalid utf8 from parsed message bodies before saving', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<invalid-utf8@example.com>',
        'mail_raw_mime' => implode("\r\n", [
            'From: Lotte <lotte@example.com>',
            'To: support@example.com',
            'Subject: Encoding',
            'Content-Type: text/plain; charset=utf-8',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode("Hello\r\n\r\nInvalid byte: \xC3\r\n\r\nRegards\r\nLotte"),
        ]),
    ]);

    $body = app(ParseMessageBody::class)->handle($message);

    expect(mb_check_encoding($body->full_text, 'UTF-8'))->toBeTrue()
        ->and(mb_check_encoding($body->text, 'UTF-8'))->toBeTrue()
        ->and($body->text)->toContain('Invalid byte:');
});

it('keeps quoted text utf8-safe when quoted lines contain multibyte characters', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $message = SupportTickets::message($ticket, [
        'mail_message_id' => '<quoted-utf8@example.com>',
        'mail_raw_mime' => SupportTickets::rawEmailFixture('quoted-multibyte-reply.eml'),
    ]);

    $body = app(ParseMessageBody::class)->handle($message);

    expect($body->quoted_text)->toContain('✅')
        ->and(mb_check_encoding($body->quoted_text, 'UTF-8'))->toBeTrue();
});
