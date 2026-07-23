<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonyHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class HtmlSanitizer
{
    protected static ?SymfonyHtmlSanitizer $sanitizer = null;

    public static function sanitize(string $html): string
    {
        static::$sanitizer ??= new SymfonyHtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->allowAttribute('class', allowedElements: '*')
                ->allowAttribute('style', allowedElements: '*')
                ->allowAttribute('width', allowedElements: 'img')
                ->allowAttribute('height', allowedElements: 'img')
                ->withMaxInputLength(500000),
        );

        return static::$sanitizer->sanitize($html);
    }
}
