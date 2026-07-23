<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use DOMDocument;
use DOMElement;
use DOMNode;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\ValueObjects\OutgoingDraftMessageContent;
use Rasmuscnielsen\LaravelSupportTickets\ValueObjects\TicketReplySignature;

class BuildOutgoingDraftMessageContent
{
    public function __construct(
        protected BuildQuotedMessageContent $buildQuotedMessageContent,
        protected BuildOutgoingMessageText $buildOutgoingMessageText,
        protected BuildOutgoingMessageHtml $buildOutgoingMessageHtml,
        protected ConvertPlainTextToEditorHtml $convertPlainTextToEditorHtml,
    ) {}

    public function handle(Message $draft, ?TicketReplySignature $signature): OutgoingDraftMessageContent
    {
        $draft->loadMissing('content', 'parent.content');

        $text = $this->trimTextForSending((string) $draft->content?->text);
        $html = $this->editorHtml($draft);
        $sentHtml = $html ?? $this->convertPlainTextToEditorHtml->handle($text);
        $signatureText = $this->signatureText($signature);
        $signatureHtml = $this->signatureHtml($signature);
        $quote = $this->buildQuotedMessageContent->handle($draft->parent);

        return new OutgoingDraftMessageContent(
            draftText: $text,
            draftHtml: $html,
            sentText: $this->buildOutgoingMessageText->handle($text, $signatureText, $quote->text),
            sentHtml: $this->buildOutgoingMessageHtml->handle($sentHtml, $signatureHtml, $quote->html),
            signatureText: $signatureText,
            quotedText: $quote->text,
            editorHtml: $html,
        );
    }

    protected function signatureText(?TicketReplySignature $signature): ?string
    {
        $text = $this->signatureTextForSending((string) $signature?->text);

        return $text !== '' ? $text : null;
    }

    protected function editorHtml(Message $draft): ?string
    {
        $html = $this->trimHtmlForSending((string) $draft->content?->html);

        return $html !== '' ? $html : null;
    }

    protected function signatureHtml(?TicketReplySignature $signature): ?string
    {
        if (! $signature) {
            return null;
        }

        if ($signature->hasHtml()) {
            $html = trim((string) $signature->html);

            return $html !== '' ? $html : null;
        }

        $html = $this->signatureTextToHtml($signature->text);

        return $html !== '' ? $html : null;
    }

    protected function signatureTextToHtml(string $text): string
    {
        $text = $this->signatureTextForSending($text);

        if ($text === '') {
            return '';
        }

        $leadingBlankLines = strlen($text) - strlen(ltrim($text, "\n"));

        return str_repeat("<p></p>\n", $leadingBlankLines).$this->convertPlainTextToEditorHtml->handle($text);
    }

    protected function trimTextForSending(string $text): string
    {
        $text = preg_replace('/\R/u', "\n", $text) ?? $text;
        $text = preg_replace('/[ \t]+\n/u', "\n", $text) ?? $text;

        return trim($text);
    }

    protected function signatureTextForSending(string $text): string
    {
        $text = preg_replace('/\R/u', "\n", $text) ?? $text;
        $text = preg_replace('/[ \t]+\n/u', "\n", $text) ?? $text;

        return rtrim($text);
    }

    protected function trimHtmlForSending(string $html): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $internalErrorsState = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<meta charset="UTF-8"><div id="support-ticket-message-root">'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($internalErrorsState);
        }

        $root = $loaded ? $document->getElementById('support-ticket-message-root') : null;

        if (! $root) {
            return $html;
        }

        $this->removeBlankTextNodes($root);
        $this->removeBlankEdges($root);

        return collect(iterator_to_array($root->childNodes))
            ->map(fn (DOMNode $node): string => $document->saveHTML($node) ?: '')
            ->implode('');
    }

    protected function removeBlankTextNodes(DOMElement $element): void
    {
        foreach (iterator_to_array($element->childNodes) as $childNode) {
            if ($childNode instanceof DOMElement) {
                $this->removeBlankTextNodes($childNode);
            }

            if ($childNode->nodeType === XML_TEXT_NODE && trim($childNode->textContent) === '') {
                $element->removeChild($childNode);
            }
        }
    }

    protected function removeBlankEdges(DOMElement $element): void
    {
        while ($element->firstChild && $this->isBlankHtmlNode($element->firstChild)) {
            $element->removeChild($element->firstChild);
        }

        while ($element->lastChild && $this->isBlankHtmlNode($element->lastChild)) {
            $element->removeChild($element->lastChild);
        }
    }

    protected function isBlankHtmlNode(DOMNode $node): bool
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return trim($node->textContent) === '';
        }

        if (! ($node instanceof DOMElement)) {
            return false;
        }

        if (strtolower($node->tagName) === 'br') {
            return true;
        }

        if (trim(str_replace("\u{00A0}", ' ', $node->textContent)) !== '') {
            return false;
        }

        foreach (iterator_to_array($node->childNodes) as $childNode) {
            if (! $this->isBlankHtmlNode($childNode)) {
                return false;
            }
        }

        return true;
    }
}
