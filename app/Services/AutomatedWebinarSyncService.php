<?php

namespace App\Services;

use App\Models\Event;
use Carbon\Carbon;

class AutomatedWebinarSyncService
{
    public const PHASE_CANCELLED = 'CANCELLED';

    public const PHASE_PRE_EVENT = 'PRE_EVENT';

    public const PHASE_LIVE = 'LIVE';

    public const PHASE_ENDED = 'ENDED';

    /**
     * Compute authoritative server-side UTC synchronization state for an automated webinar.
     * Immune to local client system clock manipulation.
     *
     * @return array{
     *     phase: string,
     *     server_now_epoch_ms: int,
     *     starts_at_epoch_ms: int,
     *     ends_at_epoch_ms: int,
     *     duration_seconds: int,
     *     elapsed_seconds: int,
     *     remaining_until_start_seconds: int,
     *     remaining_live_seconds: int,
     *     formatted_countdown: string,
     *     video_url: string|null
     * }
     */
    public function buildSyncState(Event $event, ?Carbon $nowUtc = null): array
    {
        $now = ($nowUtc ?? Carbon::now('UTC'))->copy()->setTimezone('UTC');
        $startsAt = $event->starts_at->copy()->setTimezone('UTC');
        $endsAt = $event->ends_at->copy()->setTimezone('UTC');

        $durationSeconds = max(0, (int) $startsAt->diffInSeconds($endsAt, false));

        if ($event->isCancelled()) {
            $phase = self::PHASE_CANCELLED;
            $elapsed = 0;
            $remainingUntilStart = 0;
            $remainingLive = 0;
        } elseif ($now->lt($startsAt)) {
            $phase = self::PHASE_PRE_EVENT;
            $elapsed = 0;
            $remainingUntilStart = max(0, (int) $now->diffInSeconds($startsAt, false));
            $remainingLive = $durationSeconds;
        } elseif ($now->gte($endsAt)) {
            $phase = self::PHASE_ENDED;
            $elapsed = $durationSeconds;
            $remainingUntilStart = 0;
            $remainingLive = 0;
        } else {
            $phase = self::PHASE_LIVE;
            $elapsed = max(0, (int) $startsAt->diffInSeconds($now, false));
            $remainingUntilStart = 0;
            $remainingLive = max(0, (int) $now->diffInSeconds($endsAt, false));
        }

        return [
            'phase' => $phase,
            'server_now_epoch_ms' => (int) $now->getTimestampMs(),
            'starts_at_epoch_ms' => (int) $startsAt->getTimestampMs(),
            'ends_at_epoch_ms' => (int) $endsAt->getTimestampMs(),
            'duration_seconds' => $durationSeconds,
            'elapsed_seconds' => $elapsed,
            'remaining_until_start_seconds' => $remainingUntilStart,
            'remaining_live_seconds' => $remainingLive,
            'formatted_countdown' => self::formatCountdown($remainingUntilStart, __('days')),
            'video_url' => $event->isCancelled() ? null : $event->webinar_video_url,
        ];
    }

    /**
     * Format countdown seconds without 24-hour gmdate wrap-around.
     */
    public static function formatCountdown(int $totalSeconds, string $dayLabel = 'days'): string
    {
        $safe = max(0, $totalSeconds);
        $days = intdiv($safe, 86400);
        $hms = gmdate('H:i:s', $safe % 86400);

        if ($days > 0) {
            return $days.' '.$dayLabel.' '.$hms;
        }

        return $hms;
    }
}
