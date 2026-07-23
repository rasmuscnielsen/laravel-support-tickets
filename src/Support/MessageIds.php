<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class MessageIds
{
    public static function normalize(?string $messageId): ?string
    {
        return filled($messageId)
            ? Str::of($messageId)->trim()->start('<')->finish('>')->value()
            : null;
    }

    public static function variants(?string $messageId): array
    {
        $normalized = self::normalize($messageId);

        if (! $normalized) {
            return [];
        }

        return collect([
            $normalized,
            trim($normalized, '<>'),
        ])->unique()->values()->all();
    }

    public static function references(mixed $references): array
    {
        if (is_string($references)) {
            $references = preg_split('/\s+/', $references) ?: [];
        }

        return collect(Arr::wrap($references))
            ->filter()
            ->map(fn (string $messageId): ?string => self::normalize($messageId))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
