<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use DOMDocument;
use DOMElement;
use DOMNode;

class PrepareRichHtmlForEmail
{
    protected const QuoteColor = '#5856d6';

    protected const DarkQuoteColor = '#ff38ff';

    public function handle(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $internalErrorsState = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<meta charset="UTF-8"><div id="support-ticket-email-root">'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($internalErrorsState);
        }

        $root = $loaded ? $document->getElementById('support-ticket-email-root') : null;

        if (! $root) {
            return $html;
        }

        foreach (iterator_to_array($root->getElementsByTagName('*')) as $element) {
            match (strtolower($element->tagName)) {
                'p' => $this->styleParagraph($document, $element),
                'ul' => $this->appendStyle($element, 'margin:0;padding-left:24px;list-style-type:disc'),
                'ol' => $this->appendStyle($element, 'margin:0;padding-left:24px;list-style-type:decimal'),
                'li' => $this->appendStyle($element, 'margin:0;padding-left:4px'),
                'a' => $this->styleLink($element),
                'blockquote' => $this->styleBlockquote($element),
                default => null,
            };
        }

        $preparedHtml = collect(iterator_to_array($root->childNodes))
            ->map(fn (DOMNode $node): string => $document->saveHTML($node) ?: '')
            ->implode('');

        if (! str_contains($preparedHtml, 'support-quoted-parent') && ! str_contains($preparedHtml, 'data-support-quoted-parent')) {
            return $preparedHtml;
        }

        return $this->quotedParentDarkModeStyles().$preparedHtml;
    }

    protected function styleParagraph(DOMDocument $document, DOMElement $element): void
    {
        if ($this->isBlankParagraph($element)) {
            while ($element->firstChild) {
                $element->removeChild($element->firstChild);
            }

            $element->appendChild($document->createTextNode("\u{00A0}"));
            $this->appendStyle($element, 'margin:0;height:12px;line-height:12px');

            return;
        }

        $this->appendStyle($element, 'margin:0;line-height:1.45');
    }

    protected function isBlankParagraph(DOMElement $element): bool
    {
        foreach (iterator_to_array($element->childNodes) as $childNode) {
            if ($childNode instanceof DOMElement && strtolower($childNode->tagName) !== 'br') {
                return false;
            }
        }

        return trim($element->textContent) === '';
    }

    protected function styleBlockquote(DOMElement $element): void
    {
        $margin = $this->isSupportQuotedParent($element)
            ? '18px 0 0 0'
            : '0';

        $this->appendStyle(
            $element,
            'margin:'.$margin.';border-left:3px solid '.self::QuoteColor.';padding-left:16px;color:'.self::QuoteColor.';font-size:inherit;line-height:1.45'
        );
    }

    protected function isSupportQuotedParent(DOMElement $element): bool
    {
        $classes = ' '.strtolower($element->getAttribute('class')).' ';

        return strtolower($element->getAttribute('data-support-quoted-parent')) === 'true'
            || str_contains($classes, ' support-quoted-parent ')
            || strtolower($element->getAttribute('type')) === 'cite';
    }

    protected function styleLink(DOMElement $element): void
    {
        if (! $this->hasBlockquoteAncestor($element)) {
            return;
        }

        $this->appendStyle($element, 'color:inherit');
    }

    protected function hasBlockquoteAncestor(DOMElement $element): bool
    {
        $parent = $element->parentNode;

        while ($parent instanceof DOMElement) {
            if (strtolower($parent->tagName) === 'blockquote') {
                return true;
            }

            $parent = $parent->parentNode;
        }

        return false;
    }

    protected function quotedParentDarkModeStyles(): string
    {
        return '<style>@media (prefers-color-scheme: dark){blockquote.support-quoted-parent,blockquote[data-support-quoted-parent="true"]{border-left-color:'.self::DarkQuoteColor.'!important;color:'.self::DarkQuoteColor.'!important}blockquote.support-quoted-parent a,blockquote[data-support-quoted-parent="true"] a{color:'.self::DarkQuoteColor.'!important}}</style>';
    }

    protected function appendStyle(DOMElement $element, string $style): void
    {
        $existingStyle = trim($element->getAttribute('style'));

        $element->setAttribute('style', trim($existingStyle.';'.$style, ';'));
    }
}
