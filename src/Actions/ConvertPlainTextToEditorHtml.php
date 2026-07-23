<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

class ConvertPlainTextToEditorHtml
{
    public function handle(string $text): string
    {
        $text = preg_replace('/\R/u', "\n", trim($text)) ?? trim($text);

        if ($text === '') {
            return '';
        }

        return collect(preg_split('/(\n{2,})/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [])
            ->map(function (string $part): string {
                if (str_starts_with($part, "\n")) {
                    return str_repeat('<p></p>', substr_count($part, "\n") - 1);
                }

                return '<p>'.str_replace("\n", '', nl2br(e(trim($part)), false)).'</p>';
            })
            ->implode('');
    }
}
