<?php

namespace Rasmuscnielsen\LaravelSupportTickets\Actions;

use EmailReplyParser\Email as ParsedEmail;
use EmailReplyParser\EmailReplyParser;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\HTMLToMarkdown\HtmlConverter;
use Rasmuscnielsen\LaravelSupportTickets\Enums\MessageParseStatus;
use Rasmuscnielsen\LaravelSupportTickets\Models\Message;
use Rasmuscnielsen\LaravelSupportTickets\Models\MessageContent;
use Throwable;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\Message as MimeMessage;
use ZBateson\MailMimeParser\Message\IMessagePart;

class ParseMessageBody
{
    public function handle(Message $message): MessageContent
    {
        try {
            [$text, $html, $parsedMessage] = $this->extractBodyParts($message);
            $text = $this->scrubUtf8($text);
            $html = $this->scrubNullableUtf8($html);
            $parsedReply = EmailReplyParser::read($text);
            $replyText = $this->scrubUtf8(trim($parsedReply->getVisibleText()));
            [$contentText, $signatureText] = $this->extractSignature($replyText);
            $contentText = $this->scrubUtf8($contentText);
            $signatureText = $this->scrubNullableUtf8($this->signatureText($parsedReply, $signatureText));

            $content = $message->content()->updateOrCreate([], [
                'text' => $contentText,
                'quoted_text' => $this->scrubNullableUtf8($this->quotedText($parsedReply)),
                'signature_text' => $signatureText,
                'full_text' => $text,
                'full_html' => $html,
                'parser_version' => 'willdurand/email-reply-parser:2',
                'parsed_at' => now(),
            ]);

            if ($parsedMessage) {
                $this->syncAttachments($message, $parsedMessage);
            }

            $message->forceFill([
                'parse_status' => MessageParseStatus::Parsed,
            ])->save();

            return $content;
        } catch (Throwable $exception) {
            $message->forceFill([
                'parse_status' => MessageParseStatus::Failed,
            ])->save();

            throw $exception;
        }
    }

    protected function extractBodyParts(Message $message): array
    {
        if ($message->mail_raw_mime) {
            $parsed = MimeMessage::from($message->mail_raw_mime, false);
            $text = $parsed->getTextContent() ?? '';
            $html = $parsed->getHtmlContent();

            if ($text === '' && $html) {
                $text = (new HtmlConverter(['strip_tags' => true]))->convert($html);
            }

            return [$text, $html, $parsed];
        }

        $message->loadMissing('content');

        $text = (string) (
            $message->content?->full_text
            ?? $message->content?->text
            ?? $message->getAttribute('normalized_text')
            ?? $message->getAttribute('text')
            ?? ''
        );
        $html = $message->content?->full_html
            ?? $message->content?->html
            ?? $message->getAttribute('normalized_html')
            ?? $message->getAttribute('html');

        if ($text === '' && $html) {
            $text = (new HtmlConverter(['strip_tags' => true]))->convert($html);
        }

        return [$text, $html, null];
    }

    protected function scrubNullableUtf8(?string $value): ?string
    {
        return $value === null ? null : $this->scrubUtf8($value);
    }

    protected function scrubUtf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_scrub($value, 'UTF-8');
    }

    protected function syncAttachments(Message $message, IMessage $parsedMessage): array
    {
        $disk = (string) config('support-tickets.attachments.disk', 'local');
        $stored = [];
        $rejections = [];

        $message->attachments()->get()->each(function ($attachment) use ($disk): void {
            if ($attachment->storage_path) {
                Storage::disk($attachment->storage_disk ?: $disk)->delete($attachment->storage_path);
            }

            $attachment->delete();
        });

        for ($index = 0; $index < $parsedMessage->getAttachmentCount(); $index++) {
            $part = $parsedMessage->getAttachmentPart($index);

            if (! $part) {
                continue;
            }

            $content = $this->attachmentContent($part);

            if ($content === null) {
                continue;
            }

            $filename = $this->attachmentFilename($part, $index);
            $disposition = $part->getContentDisposition();
            $attachment = $this->attachmentMetadata($part, $content);

            if (! $attachment['accepted']) {
                $rejections[] = [
                    'attachment_index' => $index,
                    'filename' => $filename,
                    'reason' => $attachment['reason'],
                    'declared_mime_type' => $part->getContentType('application/octet-stream'),
                ];

                continue;
            }

            $storagePath = sprintf(
                'support-attachments/%s/%s-%s',
                $message->getKey(),
                (string) Str::uuid(),
                $filename,
            );

            Storage::disk($disk)->put($storagePath, $content);

            $message->attachments()->create([
                'storage_disk' => $disk,
                'storage_path' => $storagePath,
                'filename' => $filename,
                'content_id' => $part->getContentId(),
                'mime_type' => $attachment['mime_type'],
                'disposition' => $disposition,
                'size' => strlen($content),
                'checksum' => hash('sha256', $content),
                'is_inline' => $disposition === 'inline' && str_starts_with($attachment['mime_type'], 'image/'),
                'meta' => [
                    'attachment_index' => $index,
                    'content_transfer_encoding' => $part->getContentTransferEncoding(),
                    'declared_mime_type' => $part->getContentType('application/octet-stream'),
                    'image_width' => $attachment['width'],
                    'image_height' => $attachment['height'],
                ],
            ]);

            $stored[] = [
                'attachment_index' => $index,
                'filename' => $filename,
                'mime_type' => $attachment['mime_type'],
                'size' => strlen($content),
            ];
        }

        return [
            'attachment_policy' => 'verified_images_and_allowed_files',
            'attachments_stored' => $stored,
            'attachment_rejections' => $rejections,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function attachmentExtensionMimeMap(): array
    {
        return [
            'csv' => ['text/csv', 'text/plain'],
            'doc' => ['application/msword', 'application/x-ole-storage'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'pdf' => ['application/pdf'],
            'txt' => ['text/plain'],
            'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        ];
    }

    protected function attachmentContent(IMessagePart $part): ?string
    {
        $stream = $part->getBinaryContentStream();

        if ($stream) {
            $stream->rewind();

            return $stream->getContents();
        }

        return $part->getContent();
    }

    protected function attachmentFilename(IMessagePart $part, int $index): string
    {
        $filename = $part->getFilename() ?: "attachment-{$index}";

        return Str::of($filename)
            ->replace(['/', '\\'], '-')
            ->trim()
            ->whenEmpty(fn () => "attachment-{$index}")
            ->toString();
    }

    protected function attachmentMetadata(IMessagePart $part, string $content): array
    {
        $declaredMimeType = strtolower($part->getContentType('application/octet-stream'));

        if ($this->shouldVerifyAsImage($part, $declaredMimeType)) {
            return $this->imageMetadata($part, $content);
        }

        $maxBytes = (int) config('support-tickets.attachments.max_bytes', 5 * 1024 * 1024);

        if (strlen($content) > $maxBytes) {
            return [
                'accepted' => false,
                'reason' => 'too_large',
            ];
        }

        $allowedMimeTypes = array_map('strtolower', (array) config(
            'support-tickets.attachments.inbound_allowed_mime_types',
            config('support-tickets.attachments.outbound_allowed_mime_types', [])
        ));

        if (! in_array($declaredMimeType, $allowedMimeTypes, true)) {
            return [
                'accepted' => false,
                'reason' => 'unsupported_attachment_type',
            ];
        }

        if (! $this->attachmentContentMatchesType($part, $content, $declaredMimeType)) {
            return [
                'accepted' => false,
                'reason' => 'mime_mismatch',
            ];
        }

        return [
            'accepted' => true,
            'mime_type' => $declaredMimeType,
            'width' => null,
            'height' => null,
        ];
    }

    protected function shouldVerifyAsImage(IMessagePart $part, string $declaredMimeType): bool
    {
        return str_starts_with($declaredMimeType, 'image/')
            || in_array(strtolower(pathinfo($part->getFilename() ?: '', PATHINFO_EXTENSION)), [
                'gif',
                'jpeg',
                'jpg',
                'png',
                'webp',
            ], true);
    }

    protected function attachmentContentMatchesType(IMessagePart $part, string $content, string $declaredMimeType): bool
    {
        $extension = strtolower(pathinfo($part->getFilename() ?: '', PATHINFO_EXTENSION));
        $detectedMimeType = strtolower((new \finfo(FILEINFO_MIME_TYPE))->buffer($content) ?: 'application/octet-stream');

        if ($declaredMimeType === 'application/pdf') {
            return $extension === 'pdf' && str_starts_with(ltrim($content), '%PDF-');
        }

        if (in_array($declaredMimeType, ['text/plain', 'text/csv'], true)) {
            return in_array($extension, ['txt', 'csv'], true)
                && in_array($detectedMimeType, ['text/plain', 'text/csv'], true);
        }

        $allowedDetectedMimeTypes = $this->attachmentExtensionMimeMap()[$extension] ?? [];

        return in_array($declaredMimeType, $allowedDetectedMimeTypes, true)
            && in_array($detectedMimeType, $allowedDetectedMimeTypes, true);
    }

    protected function imageMetadata(IMessagePart $part, string $content): array
    {
        $maxBytes = (int) config('support-tickets.attachments.max_bytes', 5 * 1024 * 1024);

        if (strlen($content) > $maxBytes) {
            return [
                'accepted' => false,
                'reason' => 'too_large',
            ];
        }

        $image = @getimagesizefromstring($content);

        if ($image === false) {
            return [
                'accepted' => false,
                'reason' => 'not_an_image',
            ];
        }

        $mimeType = $image['mime'] ?? $part->getContentType('application/octet-stream');
        $allowedMimeTypes = config('support-tickets.attachments.allowed_mime_types', [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
        ]);

        if (! in_array($mimeType, $allowedMimeTypes, true)) {
            return [
                'accepted' => false,
                'reason' => 'unsupported_image_type',
            ];
        }

        return [
            'accepted' => true,
            'mime_type' => $mimeType,
            'width' => $image[0] ?? null,
            'height' => $image[1] ?? null,
        ];
    }

    protected function quotedText(ParsedEmail $parsedReply): ?string
    {
        $quoted = collect($parsedReply->getFragments())
            ->filter(fn ($fragment): bool => $fragment->isHidden() && ! $fragment->isSignature() && ! $fragment->isEmpty())
            ->map(fn ($fragment): string => trim($fragment->getContent()))
            ->filter()
            ->implode("\n\n");

        return $quoted === '' ? null : $quoted;
    }

    protected function signatureText(ParsedEmail $parsedReply, ?string $visibleSignature): ?string
    {
        $hiddenSignature = collect($parsedReply->getFragments())
            ->filter(fn ($fragment): bool => $fragment->isHidden() && $fragment->isSignature() && ! $fragment->isEmpty())
            ->map(fn ($fragment): string => trim($fragment->getContent()))
            ->filter()
            ->implode("\n\n");

        $signature = collect([$visibleSignature, $hiddenSignature])
            ->filter(fn (?string $text): bool => filled($text))
            ->implode("\n\n");

        return $signature === '' ? null : $signature;
    }

    protected function extractSignature(string $replyText): array
    {
        $lines = $this->splitLines(trim($replyText));

        if (count($lines) < 2) {
            return [$replyText, null];
        }

        $signatureStart = null;

        foreach ($lines as $index => $line) {
            $normalized = mb_strtolower(trim($line));

            if ($normalized === '--' || str_starts_with($normalized, '-- ')) {
                $signatureStart = $index;
                break;
            }

            if (preg_match('/^(mvh|vh|med venlig hilsen|de bedste hilsner|venlig hilsen)\b/u', $normalized) === 1) {
                $signatureStart = $index;
                break;
            }
        }

        if ($signatureStart === null) {
            return [$replyText, null];
        }

        $body = trim(implode("\n", array_slice($lines, 0, $signatureStart)));
        $signature = trim(implode("\n", array_slice($lines, $signatureStart)));

        return [$body, $signature === '' ? null : $signature];
    }

    protected function splitLines(string $text): array
    {
        $lines = preg_split('/\R/u', $text);

        if ($lines !== false) {
            return $lines;
        }

        return explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    }
}
