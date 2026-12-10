<?php

namespace App\Services;

use DOMDocument;
use DOMElement;

class SafeEmbedFilter
{
    /**
     * Parse and validate a raw iframe embed code (or supported video URL).
     * Strips all <script> tags, inline event handlers, and non-whitelisted origins.
     *
     * @return array{provider: string, video_id: string, embed_url: string, title: string}|null
     */
    public static function parse(?string $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        // Also allow pasting a direct whitelisted video URL into the embed field.
        if (! str_contains($trimmed, '<')) {
            $direct = VideoEmbedService::parse($trimmed);
            if ($direct === null) {
                return null;
            }

            return [
                'provider' => $direct['provider'],
                'video_id' => $direct['video_id'],
                'embed_url' => $direct['embed_url'],
                'title' => 'Embedded video',
            ];
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);

        try {
            $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$trimmed.'</body></html>';
            $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        // Remove any script or dangerous elements defensively before reading attributes.
        foreach (['script', 'style', 'object', 'embed', 'applet', 'svg', 'math'] as $tag) {
            $nodes = $dom->getElementsByTagName($tag);
            for ($i = $nodes->length - 1; $i >= 0; $i--) {
                $node = $nodes->item($i);
                $node?->parentNode?->removeChild($node);
            }
        }

        $iframes = $dom->getElementsByTagName('iframe');
        if ($iframes->length === 0) {
            return null;
        }

        $iframe = $iframes->item(0);
        if (! $iframe instanceof DOMElement) {
            return null;
        }

        $src = trim($iframe->getAttribute('src'));
        if ($src === '') {
            return null;
        }

        if (str_starts_with($src, '//')) {
            $src = 'https:'.$src;
        }

        $parsed = VideoEmbedService::parse($src);
        if ($parsed === null) {
            return null;
        }

        $rawTitle = trim($iframe->getAttribute('title'));
        $cleanTitle = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags($rawTitle));
        $cleanTitle = trim(is_string($cleanTitle) ? $cleanTitle : '');
        if ($cleanTitle === '') {
            $cleanTitle = 'Embedded video';
        } elseif (mb_strlen($cleanTitle, 'UTF-8') > 160) {
            $cleanTitle = mb_substr($cleanTitle, 0, 160, 'UTF-8');
        }

        return [
            'provider' => $parsed['provider'],
            'video_id' => $parsed['video_id'],
            'embed_url' => $parsed['embed_url'],
            'title' => $cleanTitle,
        ];
    }

    /**
     * Sanitize an embed code into a canonical, safe, responsive <iframe> tag.
     * Returns null when the input has no whitelisted iframe origin.
     */
    public static function sanitize(?string $raw): ?string
    {
        $parsed = self::parse($raw);
        if ($parsed === null) {
            return null;
        }

        $safeSrc = htmlspecialchars($parsed['embed_url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeTitle = htmlspecialchars($parsed['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return sprintf(
            '<iframe src="%s" title="%s" class="w-full h-full border-0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin" sandbox="allow-scripts allow-same-origin allow-presentation"></iframe>',
            $safeSrc,
            $safeTitle
        );
    }

    public static function isValid(?string $raw): bool
    {
        return self::parse($raw) !== null;
    }

    public static function extractEmbedUrl(?string $raw): ?string
    {
        $parsed = self::parse($raw);

        return $parsed ? $parsed['embed_url'] : null;
    }

    public static function extractProviderUrl(?string $raw): ?string
    {
        $parsed = self::parse($raw);
        if ($parsed === null) {
            return null;
        }

        return match ($parsed['provider']) {
            'youtube' => 'https://www.youtube.com/watch?v='.$parsed['video_id'],
            'vimeo' => 'https://vimeo.com/'.$parsed['video_id'],
            'loom' => 'https://www.loom.com/share/'.$parsed['video_id'],
            default => null,
        };
    }
}
