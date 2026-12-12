@props([
    'config' => [],
    'timeline' => [],
    'entrySeconds' => 0,
    'ended' => false,
    'attendeeName' => null,
    'videoSelector' => null,
    'includeFutureForPlayback' => true,
    'componentId' => 'webinar-simulated-chat',
])

@php
    $service = app(\App\Services\WebinarSimulatedEngagementService::class);
    $payload = $service->buildComponentPayload(
        is_array($config) ? $config : [],
        is_array($timeline) ? $timeline : [],
        (int) $entrySeconds,
        is_string($attendeeName) ? $attendeeName : auth()->user()?->name,
        (bool) $includeFutureForPlayback
    );
    $inputId = $componentId.'-message-input';
@endphp

<section
    id="{{ $componentId }}"
    x-data="webinarSimulatedChat({
        viewerConfig: @js($payload['viewerConfig']),
        timeline: @js($payload['timeline']),
        entrySeconds: @js($payload['entrySeconds']),
        ended: @js((bool) $ended),
        attendeeName: @js($payload['attendeeName']),
        videoSelector: @js($videoSelector),
        emptyErrorMessage: @js(__('Please enter a message before sending.')),
    })"
    class="bg-surface border border-line rounded-xl shadow-2xs flex flex-col min-w-0 h-full overflow-hidden"
    aria-label="{{ __('Live Webinar Chat') }}"
>
    <!-- Header: Title & Live Simulated Viewer Counter (AC-01) -->
    <div class="px-4 py-3 border-b border-line/70 flex items-center justify-between gap-3 shrink-0">
        <div class="flex items-center gap-2 min-w-0">
            <span class="w-2 h-2 rounded-full shrink-0" :class="isEnded ? 'bg-slate-400' : 'bg-emerald-500'" aria-hidden="true"></span>
            <h2 class="text-sm font-semibold text-ink truncate">
                {{ __('Live Webinar Chat') }}
            </h2>
        </div>

        <div x-show="! isEnded"
             class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-brand-soft border border-brand/20 text-xs font-semibold text-brand shrink-0 tabular-nums"
             aria-live="off">
            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
            </svg>
            <span x-text="viewerCount.toLocaleString()">{{ $ended ? '0' : number_format($payload['initialViewerCount']) }}</span>
            <span>{{ __('watching') }}</span>
        </div>
    </div>

    {{-- Synchronized chat stream (AC-02..AC-05: plain-text Alpine binding only) --}}
    <div x-ref="feed"
         role="log"
         aria-live="polite"
         aria-relevant="additions"
         aria-label="{{ __('Chat messages') }}"
         class="flex-1 min-h-[240px] max-h-[420px] overflow-y-auto px-4 py-3 space-y-3 bg-slate-50/40">
        <template x-if="messages.length === 0">
            <p class="text-xs text-muted text-center py-8">
                {{ __('No messages yet. Messages will appear as the webinar progresses.') }}
            </p>
        </template>

        <template x-for="item in messages" :key="item.id">
            <div class="flex items-start gap-2.5 min-w-0">
                <div class="w-7 h-7 rounded-full border text-xs font-bold flex items-center justify-center shrink-0 mt-0.5"
                     :class="item.source === 'attendee' ? 'bg-brand text-white border-brand' : avatarColor(item.avatar_seed)"
                     aria-hidden="true"
                     x-text="avatarInitials(item.sender_name)">
                </div>

                <div class="min-w-0 flex-1 bg-surface border border-line/80 rounded-lg px-3 py-2">
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-xs font-semibold text-ink truncate" x-text="item.sender_name"></span>
                        <span class="text-[11px] font-mono text-muted shrink-0 tabular-nums" x-text="formatTimestamp(item.timestamp_seconds)"></span>
                    </div>
                    <p class="text-sm text-ink mt-0.5 break-words whitespace-pre-wrap" x-text="item.message"></p>
                </div>
            </div>
        </template>
    </div>

    <!-- Real Attendee Message Composer (AC-03) -->
    <form @submit.prevent="submitAttendeeMessage()" class="p-3 border-t border-line/70 bg-surface shrink-0">
        <label for="{{ $inputId }}" class="sr-only">{{ __('Message input') }}</label>
        <div class="flex items-center gap-2">
            <input id="{{ $inputId }}"
                   type="text"
                   x-model="draft"
                   maxlength="500"
                   autocomplete="off"
                   placeholder="{{ __('Type a message...') }}"
                   class="flex-1 min-w-0 min-h-11 rounded-lg border-line text-sm text-ink placeholder:text-muted focus:border-brand focus:ring-brand" />
            <button type="submit"
                    class="inline-flex min-h-11 items-center justify-center px-4 py-2 rounded-lg bg-brand hover:bg-brand-700 text-white text-sm font-semibold transition shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">
                {{ __('Send') }}
            </button>
        </div>
        <p x-show="errorMessage !== ''"
           x-cloak
           role="alert"
           class="mt-1.5 text-xs font-medium text-rose-700"
           x-text="errorMessage"></p>
    </form>
</section>
