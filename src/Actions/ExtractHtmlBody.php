<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

class ExtractHtmlBody
{
    public function handle(string $html): string
    {
        $html = $this->stripEmailCharsetMetaTags($html);

        if (preg_match('/<body\b[^>]*>(.*)<\/body>/is', $html, $matches) === 1) {
            return trim($matches[1]);
        }

        return trim($html);
    }

    protected function stripEmailCharsetMetaTags(string $html): string
    {
        return preg_replace('/<meta\b(?=[^>]*(?:charset|content-type))[^>]*>/i', '', $html) ?? $html;
    }
}
