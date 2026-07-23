<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Support;

class Utf8
{
    public static function scrub(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = str_replace("\0", '', $value);

            return mb_check_encoding($value, 'UTF-8') ? $value : mb_scrub($value, 'UTF-8');
        }

        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = self::scrub($item);
        }

        return $value;
    }
}
