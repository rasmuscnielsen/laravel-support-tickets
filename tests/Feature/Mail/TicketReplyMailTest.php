<?php

use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Storage;
use Rasmuscnielsen\LaravelSupportTickets\Actions\UpsertTicketDraft;
use Rasmuscnielsen\LaravelSupportTickets\Mail\TicketReplyMail;
use Symfony\Component\Mime\Email;
use Tests\Fixtures\SupportTicketFixtures as SupportTickets;

function symfonyTicketReplyEmail(TicketReplyMail $mail): Email
{
    $message = new Email;

    foreach ($mail->envelope()->using as $callback) {
        $callback($message);
    }

    return $message;
}

it('renders explicit rich html and text bodies unchanged', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Fallback draft text', '<p>Hello Jane</p>', [
        'mail_references' => ['<root@example.com>', '<parent@example.com>'],
    ]);

    $html = '<!doctype html><html><body><p data-token="raw">Hello Jane</p><script>kept()</script></body></html>';
    $text = "Hello Jane\n\n> Original question";

    $mail = new TicketReplyMail($draft->load('inbox'), '<reply@example.com>', $html, $text);

    $mail->assertSeeInHtml('Hello Jane');
    $mail->assertSeeInText('Hello Jane');
    $mail->assertSeeInText('> Original question');

    expect($mail->render())->toBe($html);
    expect(symfonyTicketReplyEmail($mail)->getTextBody())->toBe($text);
});

it('builds envelope and threaded reply headers from the draft', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null, [
        'mail_references' => ['<root@example.com>', '<parent@example.com>'],
    ]);

    $mail = new TicketReplyMail($draft->load('inbox'), '<reply@example.com>');

    expect($mail->envelope()->from->address)->toBe('support@example.com')
        ->and($mail->envelope()->from->name)->toBe('Example Support')
        ->and($mail->envelope()->subject)->toBe('Re: Where is my order?')
        ->and($mail->headers()->messageId)->toBe('reply@example.com')
        ->and($mail->headers()->references)->toBe(['root@example.com', 'parent@example.com'])
        ->and($mail->headers()->text)->toBe(['In-Reply-To' => '<parent@example.com>']);
});

it('renders saved full draft bodies by default', function () {
    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Actual answer', '<p>Actual answer</p>');
    $draft->content()->update([
        'full_text' => "Actual answer\n\nSaved signature",
        'full_html' => '<!doctype html><html><body><p>Actual answer</p><p>Saved signature</p></body></html>',
    ]);

    $mail = new TicketReplyMail($draft->refresh()->load('inbox'), '<reply@example.com>');

    $mail->assertSeeInHtml('Saved signature');
    $mail->assertSeeInText('Saved signature');

    expect($mail->render())->toBe('<!doctype html><html><body><p>Actual answer</p><p>Saved signature</p></body></html>');
    expect(symfonyTicketReplyEmail($mail)->getTextBody())->toBe("Actual answer\n\nSaved signature");
});

it('exposes regular draft attachments from storage', function () {
    Storage::fake('support-ticket-test');
    config()->set('support-tickets.attachments.disk', 'support-ticket-test');

    Storage::disk('support-ticket-test')->put('support-attachments/drafts/guide.pdf', 'PDF');

    $inbox = SupportTickets::inbox();
    $ticket = SupportTickets::ticket($inbox);
    $parent = SupportTickets::message($ticket);
    $draft = app(UpsertTicketDraft::class)->handle($ticket, $parent, 'Hello Jane', null);

    $draft->attachments()->create([
        'storage_path' => 'support-attachments/drafts/guide.pdf',
        'filename' => 'return-guide.pdf',
        'mime_type' => 'application/pdf',
    ]);

    $draft->attachments()->create([
        'storage_path' => 'support-attachments/drafts/logo.png',
        'filename' => 'logo.png',
        'mime_type' => 'image/png',
        'is_inline' => true,
    ]);

    $mail = new TicketReplyMail($draft->load('attachments', 'inbox'), '<reply@example.com>');

    expect($mail->attachments())->toHaveCount(1);

    $mail->assertHasAttachment(
        Attachment::fromStorageDisk('support-ticket-test', 'support-attachments/drafts/guide.pdf')
            ->as('return-guide.pdf')
            ->withMime('application/pdf')
    );
});
