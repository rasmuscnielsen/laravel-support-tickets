<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

class BuildOutgoingMessageHtml
{
    public function __construct(
        protected PrepareRichHtmlForEmail $prepareRichHtmlForEmail,
    ) {}

    public function handle(?string $html, ?string $signatureHtml, ?string $quotedHtml): ?string
    {
        $body = collect([
            $html,
            $signatureHtml,
            $quotedHtml,
        ])
            ->filter(fn (?string $part): bool => filled($part))
            ->implode("\n<p></p>\n");

        if ($body === '') {
            return null;
        }

        return $this->document($this->prepareRichHtmlForEmail->handle($body));
    }

    protected function document(string $body): string
    {
        return '<html aria-label="message body">
<head>
<meta http-equiv="content-type" content="text/html; charset=UTF-8">
</head>
<body style="overflow-wrap: break-word; -webkit-nbsp-mode: space; line-break: after-white-space;">
'.$body.'
</body>
</html>';
    }
}
