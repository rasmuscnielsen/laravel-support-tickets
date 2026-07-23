<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Str;

class ConvertRichHtmlToText
{
    public function handle(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $internalErrorsState = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<meta charset="UTF-8"><div id="support-ticket-text-root">'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($internalErrorsState);
        }

        $root = $loaded ? $document->getElementById('support-ticket-text-root') : null;

        if (! $root) {
            return '';
        }

        $lines = [];

        foreach (iterator_to_array($root->childNodes) as $node) {
            $this->appendNode($node, $lines);
        }

        $text = implode("\n", $lines);

        return trim($text);
    }

    /**
     * @param  array<int, string>  $lines
     */
    protected function appendNode(DOMNode $node, array &$lines): void
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = $this->normalizeInlineText($node->textContent);

            if ($text !== '') {
                $lines[] = $text;
            }

            return;
        }

        if (! ($node instanceof DOMElement)) {
            return;
        }

        match (strtolower($node->tagName)) {
            'p' => $this->appendParagraph($node, $lines),
            'br' => $this->appendBlankLine($lines),
            'ul' => $this->appendList($node, $lines, '- '),
            'ol' => $this->appendList($node, $lines, '1. '),
            'blockquote' => $this->appendBlockquote($node, $lines),
            default => $this->appendChildren($node, $lines),
        };
    }

    /**
     * @param  array<int, string>  $lines
     */
    protected function appendParagraph(DOMElement $element, array &$lines): void
    {
        $text = $this->inlineText($element);

        if ($text === '') {
            $this->appendBlankLine($lines);

            return;
        }

        foreach (explode("\n", $text) as $line) {
            $lines[] = $line;
        }
    }

    /**
     * @param  array<int, string>  $lines
     */
    protected function appendList(DOMElement $element, array &$lines, string $marker): void
    {
        foreach (iterator_to_array($element->childNodes) as $childNode) {
            if (! $childNode instanceof DOMElement || strtolower($childNode->tagName) !== 'li') {
                continue;
            }

            $text = $this->inlineText($childNode);

            if ($text !== '') {
                $lines[] = $marker.$text;
            }
        }
    }

    /**
     * @param  array<int, string>  $lines
     */
    protected function appendBlockquote(DOMElement $element, array &$lines): void
    {
        $quotedLines = [];

        foreach (iterator_to_array($element->childNodes) as $childNode) {
            $this->appendNode($childNode, $quotedLines);
        }

        if ($quotedLines === []) {
            return;
        }

        foreach ($quotedLines as $line) {
            $lines[] = '> '.$line;
        }
    }

    /**
     * @param  array<int, string>  $lines
     */
    protected function appendChildren(DOMElement $element, array &$lines): void
    {
        foreach (iterator_to_array($element->childNodes) as $childNode) {
            $this->appendNode($childNode, $lines);
        }
    }

    /**
     * @param  array<int, string>  $lines
     */
    protected function appendBlankLine(array &$lines): void
    {
        if ($lines !== []) {
            $lines[] = '';
        }
    }

    protected function inlineText(DOMNode $node): string
    {
        return $this->normalizeInlineText($this->inlineFragment($node));
    }

    protected function inlineFragment(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return html_entity_decode(str_replace("\u{00A0}", ' ', $node->textContent), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if (! ($node instanceof DOMElement)) {
            return '';
        }

        if (strtolower($node->tagName) === 'br') {
            return "\n";
        }

        return collect(iterator_to_array($node->childNodes))
            ->map(fn (DOMNode $childNode): string => $this->inlineFragment($childNode))
            ->implode('');
    }

    protected function normalizeInlineText(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/[ \t]*\n[ \t]*/u', "\n", $text) ?? $text;

        return Str::of($text)
            ->trim()
            ->value();
    }
}
