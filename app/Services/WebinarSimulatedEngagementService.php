<?php

namespace App\Services;

class WebinarSimulatedEngagementService
{
    public const MAX_TIMELINE_ENTRIES = 500;

    public const MAX_MESSAGE_LENGTH = 500;

    public const MAX_SENDER_NAME_LENGTH = 80;

    public const MAX_AVATAR_SEED_LENGTH = 64;

    public const MAX_VIEWERS_CEILING = 100000;

    public const MIN_TICK_INTERVAL_MS = 1000;

    public const MAX_TICK_INTERVAL_MS = 15000;

    /**
     * Normalize and bound viewer count dynamics configuration.
     *
     * @param  array<string, mixed>  $config
     * @return array{min_viewers: int, max_viewers: int, max_step_per_tick: int, tick_interval_ms: int, seed: int}
     */
    public function normalizeViewerConfig(array $config): array
    {
        $min = isset($config['min_viewers']) && is_numeric($config['min_viewers'])
            ? (int) $config['min_viewers']
            : 0;
        $max = isset($config['max_viewers']) && is_numeric($config['max_viewers'])
            ? (int) $config['max_viewers']
            : $min;

        $min = max(0, min(self::MAX_VIEWERS_CEILING, $min));
        $max = max($min, min(self::MAX_VIEWERS_CEILING, $max));

        $spread = $max - $min;
        $defaultStep = max(1, min(5, (int) ceil($spread * 0.08)));

        $maxStep = isset($config['max_step_per_tick']) && is_numeric($config['max_step_per_tick'])
            ? (int) $config['max_step_per_tick']
            : $defaultStep;
        $maxStep = max(1, min(max(1, $spread), $maxStep));

        $tickIntervalMs = isset($config['tick_interval_ms']) && is_numeric($config['tick_interval_ms'])
            ? (int) $config['tick_interval_ms']
            : 3500;
        $tickIntervalMs = max(self::MIN_TICK_INTERVAL_MS, min(self::MAX_TICK_INTERVAL_MS, $tickIntervalMs));

        $seed = isset($config['seed']) && is_numeric($config['seed'])
            ? abs((int) $config['seed'])
            : 17;

        return [
            'min_viewers' => $min,
            'max_viewers' => $max,
            'max_step_per_tick' => $maxStep,
            'tick_interval_ms' => $tickIntervalMs,
            'seed' => $seed,
        ];
    }

    /**
     * Compute a smooth, bounded simulated viewer count for a given playback second.
     * Mirrors the frontend curve formula so server and client remain consistent.
     *
     * @param  array<string, mixed>  $viewerConfig
     */
    public function computeViewerCount(array $viewerConfig, int $elapsedSeconds, ?int $previousCount = null): int
    {
        $cfg = $this->normalizeViewerConfig($viewerConfig);
        $min = $cfg['min_viewers'];
        $max = $cfg['max_viewers'];

        if ($min === $max) {
            return $min;
        }

        $t = max(0, $elapsedSeconds);
        $seed = $cfg['seed'];

        // Smooth organic oscillation (primary slow wave + gentle secondary harmonic) mapped to [0, 1].
        $primary = sin(($t / 45.0) + ($seed * 0.37));
        $secondary = sin(($t / 13.0) + ($seed * 1.13)) * 0.35;
        $normalized = ($primary + $secondary) / 1.35;
        $ratio = max(0.0, min(1.0, ($normalized + 1.0) / 2.0));

        $target = (int) round($min + (($max - $min) * $ratio));

        if ($previousCount === null) {
            return max($min, min($max, $target));
        }

        $clampedPrevious = max($min, min($max, $previousCount));
        $delta = $target - $clampedPrevious;
        $maxStep = $cfg['max_step_per_tick'];

        if (abs($delta) > $maxStep) {
            $delta = $delta > 0 ? $maxStep : -$maxStep;
        }

        return max($min, min($max, $clampedPrevious + $delta));
    }

    /**
     * Validate, clean, and chronologically sort scripted timeline chat entries.
     *
     * @param  array<int|string, mixed>  $rawTimeline
     * @return list<array{id: string, timestamp_seconds: int, sender_name: string, avatar_seed: string, message: string, source: string}>
     */
    public function sanitizeTimeline(array $rawTimeline): array
    {
        $indexed = [];
        $order = 0;

        foreach ($rawTimeline as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            if (! isset($entry['timestamp_seconds']) || ! is_numeric($entry['timestamp_seconds'])) {
                continue;
            }

            $timestamp = (int) floor((float) $entry['timestamp_seconds']);
            if ($timestamp < 0) {
                continue;
            }

            $senderName = $this->cleanText($entry['sender_name'] ?? null, self::MAX_SENDER_NAME_LENGTH);
            $message = $this->cleanText($entry['message'] ?? null, self::MAX_MESSAGE_LENGTH);

            if ($senderName === '' || $message === '') {
                continue;
            }

            $avatarSeed = $this->cleanText($entry['avatar_seed'] ?? $senderName, self::MAX_AVATAR_SEED_LENGTH);
            if ($avatarSeed === '') {
                $avatarSeed = $senderName;
            }

            $indexed[] = [
                'order' => $order,
                'timestamp_seconds' => $timestamp,
                'sender_name' => $senderName,
                'avatar_seed' => $avatarSeed,
                'message' => $message,
            ];

            $order++;

            if ($order >= self::MAX_TIMELINE_ENTRIES) {
                break;
            }
        }

        usort($indexed, static function (array $a, array $b): int {
            if ($a['timestamp_seconds'] !== $b['timestamp_seconds']) {
                return $a['timestamp_seconds'] <=> $b['timestamp_seconds'];
            }

            return $a['order'] <=> $b['order'];
        });

        $result = [];
        foreach ($indexed as $idx => $item) {
            $result[] = [
                'id' => 'script-'.$idx,
                'timestamp_seconds' => $item['timestamp_seconds'],
                'sender_name' => $item['sender_name'],
                'avatar_seed' => $item['avatar_seed'],
                'message' => $item['message'],
                'source' => 'scripted',
            ];
        }

        return $result;
    }

    /**
     * Filter timeline entries to only those occurring at or before the attendee's current timestamp.
     * Prevents leaking future scripted chat messages to late-joining attendees (AC-04).
     *
     * @param  array<int|string, mixed>  $rawTimeline
     * @return list<array{id: string, timestamp_seconds: int, sender_name: string, avatar_seed: string, message: string, source: string}>
     */
    public function visibleTimelineAt(array $rawTimeline, int $currentSeconds): array
    {
        $cutoff = max(0, $currentSeconds);
        $sanitized = $this->sanitizeTimeline($rawTimeline);

        return array_values(array_filter(
            $sanitized,
            static fn (array $entry): bool => $entry['timestamp_seconds'] <= $cutoff
        ));
    }

    /**
     * Escape plain text strictly for safe HTML rendering (AC-05).
     */
    public function escapeForHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Build a complete, safe payload ready for the <x-webinar-simulated-chat> component.
     *
     * @param  array<string, mixed>  $viewerConfig
     * @param  array<int|string, mixed>  $rawTimeline
     * @return array<string, mixed>
     */
    public function buildComponentPayload(
        array $viewerConfig,
        array $rawTimeline,
        int $entrySeconds = 0,
        ?string $attendeeName = null,
        bool $includeFutureForPlayback = true
    ): array {
        $normalizedConfig = $this->normalizeViewerConfig($viewerConfig);
        $safeEntry = max(0, $entrySeconds);
        $fullTimeline = $this->sanitizeTimeline($rawTimeline);
        $initialHistory = array_values(array_filter(
            $fullTimeline,
            static fn (array $entry): bool => $entry['timestamp_seconds'] <= $safeEntry
        ));

        $cleanAttendee = $this->cleanText($attendeeName, self::MAX_SENDER_NAME_LENGTH);

        return [
            'viewerConfig' => $normalizedConfig,
            'entrySeconds' => $safeEntry,
            'initialViewerCount' => $this->computeViewerCount($normalizedConfig, $safeEntry),
            'initialMessages' => $initialHistory,
            'timeline' => $includeFutureForPlayback ? $fullTimeline : $initialHistory,
            'attendeeName' => $cleanAttendee !== '' ? $cleanAttendee : __('You'),
        ];
    }

    private function cleanText(mixed $value, int $maxLength): string
    {
        if (! is_string($value)) {
            return '';
        }

        // Remove ASCII control characters (except space) and normalize whitespace.
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $value);
        if (! is_string($cleaned)) {
            return '';
        }

        $cleaned = trim(preg_replace('/\s+/u', ' ', $cleaned) ?? '');
        if ($cleaned === '') {
            return '';
        }

        return mb_substr($cleaned, 0, $maxLength, 'UTF-8');
    }
}
