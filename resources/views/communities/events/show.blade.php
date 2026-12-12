<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:justify-between sm:items-center">
            <div class="flex items-center space-x-3">
                <a href="{{ route('communities.events.index', $community) }}" class="text-sm text-brand-600 hover:text-brand-700 font-semibold inline-flex items-center transition">
                    &larr; {{ __('Back to Calendar') }}
                </a>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @can('update', $event)
                    @if (! $event->isCancelled())
                        <a href="{{ route('communities.events.edit', [$community, $event]) }}" class="inline-flex items-center px-3.5 py-1.5 bg-white border border-slate-300 rounded-xl font-semibold text-xs text-slate-700 uppercase tracking-wider shadow-xs hover:bg-slate-50 transition">
                            {{ __('Edit Event') }}
                        </a>
                    @endif
                @endcan

                @can('cancel', $event)
                    @if (! $event->isCancelled())
                        <form method="POST" action="{{ route('communities.events.cancel', [$community, $event]) }}" onsubmit="return confirm('{{ __('Are you sure you want to cancel this event?') }}');">
                            @csrf
                            <button type="submit" class="inline-flex items-center px-3.5 py-1.5 bg-rose-600 border border-transparent rounded-xl font-semibold text-xs text-white uppercase tracking-wider hover:bg-rose-700 transition shadow-xs">
                                {{ __('Cancel Event') }}
                            </button>
                        </form>
                    @endif
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-8 sm:py-10">
        <div class="{{ $event->isAutomatedWebinar() && ! $event->isCancelled() ? 'max-w-6xl' : 'max-w-3xl' }} mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))
                <div class="p-4 font-medium text-sm text-emerald-800 bg-emerald-50 rounded-xl border border-emerald-200 shadow-xs flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                        </svg>
                        <span>{{ __(session('status')) }}</span>
                    </div>
                </div>
            @endif

            <!-- Event Details Card -->
            <div class="bg-white rounded-2xl shadow-xs border {{ $event->isCancelled() ? 'border-rose-200' : 'border-slate-200/80' }} p-6 sm:p-8 space-y-6">
                <!-- Status Banner -->
                @if ($event->isCancelled())
                    <div class="p-4 bg-rose-50 border border-rose-200 rounded-xl flex items-center space-x-3">
                        <svg class="w-5 h-5 text-rose-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
                        </svg>
                        <div>
                            <h4 class="text-sm font-bold text-rose-800">{{ __('This event has been cancelled') }}</h4>
                            <p class="text-xs text-rose-600">{{ __('The organizer cancelled this session. Meeting links are no longer available.') }}</p>
                        </div>
                    </div>
                @endif

                <div>
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        @if ($event->isCancelled())
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                {{ __('CANCELLED') }}
                            </span>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                {{ __('SCHEDULED') }}
                            </span>
                        @endif
                        <span class="text-xs font-semibold text-brand-700 bg-brand-50 px-2.5 py-0.5 rounded-full border border-brand-200">
                            {{ __('Timezone:') }} {{ $event->timezone }}
                        </span>
                        @if ($event->isAutomatedWebinar())
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-sky-50 text-sky-700 border border-sky-200">
                                {{ __('Automated Webinar') }}
                            </span>
                        @endif
                    </div>

                    <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight {{ $event->isCancelled() ? 'line-through text-slate-400' : '' }}">
                        {{ $event->title }}
                    </h1>
                </div>

                <!-- Date & Time Box -->
                <div class="bg-slate-50 rounded-xl p-5 border border-slate-100 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Date & Time') }}</div>
                        <div class="text-base font-bold text-slate-900 mt-1">
                            {{ $event->localStartsAt()->translatedFormat('l, M d, Y') }}
                        </div>
                        <div class="text-sm text-slate-600 mt-0.5">
                            {{ $event->localStartsAt()->format('H:i') }} &ndash; {{ $event->localEndsAt()->format('H:i') }}
                            <span class="font-medium text-brand-600">({{ $event->timezone }})</span>
                        </div>
                    </div>

                    <div>
                        <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Organizer') }}</div>
                        <div class="text-base font-bold text-slate-900 mt-1">
                            {{ $event->creator->name ?? __('Creator') }}
                        </div>
                        <div class="text-xs text-slate-500 mt-0.5">
                            {{ __('Community Creator') }}
                        </div>
                    </div>
                </div>

                <!-- Automated Scheduled Webinar Broadcast Stage OR Standard Meeting Link -->
                @if (! $event->isCancelled())
                    @if ($event->isAutomatedWebinar() && isset($webinarSync))
                        <div x-data
                             class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch"
                             @webinar-timeupdate="document.getElementById('webinar-simulated-chat')?.dispatchEvent(new CustomEvent('webinar-timeupdate', { detail: $event.detail }))"
                             @webinar-ended="document.getElementById('webinar-simulated-chat')?.dispatchEvent(new CustomEvent('webinar-ended'))">
                            <div class="lg:col-span-8 min-w-0">
                        <section
                            x-data="automatedWebinarPlayer({
                                sync: @js($webinarSync),
                                syncUrl: @js(route('communities.events.sync', [$community, $event])),
                                dayLabel: @js(__('days')),
                            })"
                            class="rounded-xl border border-line bg-slate-950 text-white overflow-hidden shadow-xs"
                            aria-label="{{ __('Automated Scheduled Webinar') }}"
                        >
                            <!-- PRE-EVENT Waiting Room & Countdown (AC-01, AC-04, AC-06) -->
                            <div x-show="phase === 'PRE_EVENT'" class="p-6 sm:p-10 text-center space-y-5">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white/10 text-teal-200 border border-white/15">
                                    <span class="w-2 h-2 rounded-full bg-teal-400"></span>
                                    {{ __('Waiting Room') }}
                                </span>

                                <div>
                                    <p class="text-xs uppercase tracking-wider text-slate-300">{{ __('Starts in') }}</p>
                                    <div class="mt-2 text-3xl sm:text-5xl font-bold tracking-tight tabular-nums font-mono text-white"
                                         x-text="formatTime(countdownSeconds)">
                                        {{ $webinarSync['formatted_countdown'] }}
                                    </div>
                                </div>

                                <div class="pt-1">
                                    <button type="button"
                                            x-show="! hasJoinedRoom"
                                            @click="joinBroadcastRoom()"
                                            class="inline-flex min-h-11 items-center justify-center px-5 py-2.5 rounded-lg bg-brand hover:bg-teal-600 text-white text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-300">
                                        {{ __('Join Broadcast Room') }}
                                    </button>
                                    <p x-show="hasJoinedRoom" x-cloak class="text-xs text-teal-200 font-medium">
                                        {{ __('Ready for broadcast — playback starts automatically at the scheduled time.') }}
                                    </p>
                                </div>
                            </div>

                            <!-- LIVE Synchronized Broadcast Player (AC-02, AC-03, AC-04, EUR-98) -->
                            <div x-show="phase === 'LIVE'" x-cloak class="relative">
                                <div class="relative aspect-video bg-black">
                                    @php
                                        $videoSrc = (string) ($webinarSync['video_url'] ?? '');
                                        $isHlsUrl = str_ends_with(strtolower((string) parse_url($videoSrc, PHP_URL_PATH)), '.m3u8');
                                    @endphp
                                    <video x-ref="video"
                                           @if (! $isHlsUrl && $videoSrc !== '') src="{{ $videoSrc }}" @endif
                                           playsinline
                                           preload="metadata"
                                           disablepictureinpicture
                                           controlslist="nodownload noplaybackrate nofullscreen"
                                           @contextmenu.prevent
                                           class="w-full h-full object-contain bg-black">
                                    </video>

                                    <!-- Live Badge -->
                                    <div class="absolute top-3 left-3 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-rose-600/95 text-white text-xs font-semibold shadow-sm">
                                        <span class="w-2 h-2 rounded-full bg-white"></span>
                                        <span>{{ __('Live Broadcast') }}</span>
                                    </div>

                                    <!-- Buffering Overlay while loading large MP4 metadata or HLS chunks (EUR-98 AC-01) -->
                                    <div x-show="isBuffering && ! mediaError && ! autoplayBlocked"
                                         x-cloak
                                         role="status"
                                         aria-live="polite"
                                         class="absolute inset-0 flex items-center justify-center bg-slate-950/65 p-4">
                                        <div class="inline-flex items-center gap-3 px-4 py-3 rounded-xl bg-slate-900/95 border border-white/15 text-sm font-medium text-white shadow-lg">
                                            <svg class="w-5 h-5 text-teal-400 motion-safe:animate-spin shrink-0" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                            </svg>
                                            <span>{{ __('Connecting to broadcast stream...') }}</span>
                                        </div>
                                    </div>

                                    <!-- Media Error Recovery Overlay (EUR-98 AC-03) -->
                                    <div x-show="mediaError"
                                         x-cloak
                                         role="alert"
                                         class="absolute inset-0 flex items-center justify-center bg-slate-950/80 p-4">
                                        <div class="text-center space-y-3 max-w-sm bg-slate-900/95 border border-rose-500/30 rounded-xl p-5 shadow-lg">
                                            <p class="text-sm text-slate-100">
                                                {{ __('Unable to load the broadcast video. Please check your connection and try again.') }}
                                            </p>
                                            <button type="button"
                                                    @click="retryPlayback()"
                                                    class="inline-flex min-h-11 items-center justify-center px-5 py-2.5 rounded-lg bg-brand hover:bg-teal-600 text-white text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-300">
                                                {{ __('Reconnect') }}
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Prominent Unmute Overlay when Browser Autoplay forces muted start (AC-04) -->
                                    <div x-show="needsUnmuteOverlay && ! autoplayBlocked && ! isBuffering && ! mediaError"
                                         x-cloak
                                         class="absolute inset-0 flex items-center justify-center bg-slate-950/45 p-4">
                                        <div class="text-center space-y-2.5 max-w-sm bg-slate-900/95 border border-white/15 rounded-xl p-5 shadow-lg">
                                            <p class="text-xs text-slate-200">
                                                {{ __('Browser paused audio automatically. Click to unmute.') }}
                                            </p>
                                            <button type="button"
                                                    @click="unmute()"
                                                    class="inline-flex min-h-11 items-center justify-center gap-2 px-5 py-2.5 rounded-lg bg-brand hover:bg-teal-600 text-white text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-300">
                                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.536 8.464a5 5 0 010 7.072m2.828-9.9a9 9 0 010 12.728M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z" />
                                                </svg>
                                                <span>{{ __('Enable Sound') }}</span>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Fallback Interactive Join CTA if browser blocks even muted autoplay (AC-04) -->
                                    <div x-show="autoplayBlocked && ! mediaError"
                                         x-cloak
                                         class="absolute inset-0 flex items-center justify-center bg-slate-950/75 p-4">
                                        <div class="text-center space-y-3 max-w-sm">
                                            <p class="text-sm text-slate-200">{{ __('Click to start synchronized playback.') }}</p>
                                            <button type="button"
                                                    @click="joinBroadcastRoom()"
                                                    class="inline-flex min-h-11 items-center justify-center px-5 py-2.5 rounded-lg bg-brand hover:bg-teal-600 text-white text-sm font-semibold transition">
                                                {{ __('Join Broadcast Room') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Synchronized Non-Scrubbable Control Bar (AC-03) -->
                                <div class="px-4 py-3 bg-slate-900 border-t border-white/10 space-y-2">
                                    <div class="w-full h-1.5 bg-slate-700 rounded-full overflow-hidden pointer-events-none" aria-hidden="true">
                                        <div class="h-full bg-brand transition-all duration-300" :style="'width: ' + progressPercent + '%'"></div>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-300">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <span class="font-mono tabular-nums text-white" x-text="formatTime(elapsedSeconds) + ' / ' + formatTime(durationSeconds)"></span>
                                            <span class="text-slate-400 hidden sm:inline">&bull; {{ __('Synchronized playback — seeking is disabled for attendees') }}</span>
                                        </div>

                                        <button type="button"
                                                @click="toggleMute()"
                                                class="inline-flex min-h-9 items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white font-semibold transition">
                                            <span x-text="isMuted ? @js(__('Unmute')) : @js(__('Mute'))"></span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- ENDED Webinar Conclusion State (AC-05, AC-06) -->
                            <div x-show="phase === 'ENDED'" x-cloak class="p-6 sm:p-10 text-center space-y-3">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-white/10 text-slate-200 border border-white/15">
                                    {{ __('Webinar Concluded') }}
                                </span>
                                <h2 class="text-lg sm:text-xl font-bold text-white">
                                    {{ __('This scheduled webinar broadcast has ended.') }}
                                </h2>
                            </div>
                        </section>
                            </div>

                            <!-- Synchronized Simulated Viewers & Timeline Chat (EUR-95) -->
                            <div class="lg:col-span-4 min-w-0">
                                <x-webinar-simulated-chat
                                    :config="$event->simulated_viewer_config ?? []"
                                    :timeline="$event->simulated_chat_script ?? []"
                                    :entry-seconds="(int) $webinarSync['elapsed_seconds']"
                                    :ended="$webinarSync['phase'] === \App\Services\AutomatedWebinarSyncService::PHASE_ENDED"
                                />
                            </div>
                        </div>
                    @elseif ($event->meeting_url)
                        <div class="p-4 bg-brand-50/60 border border-brand-200/80 rounded-xl flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h4 class="text-sm font-semibold text-brand-900">{{ __('Online Meeting Link') }}</h4>
                                <p class="text-xs text-brand-700 mt-0.5">{{ __('Click below to join the call when the session begins.') }}</p>
                            </div>
                            <a href="{{ $event->meeting_url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-4 py-2 bg-brand-600 hover:bg-brand-500 text-white rounded-xl text-xs font-bold uppercase tracking-wider shadow-sm transition active:scale-[0.99]">
                                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                </svg>
                                {{ __('Join Call') }}
                            </a>
                        </div>
                    @else
                        <p class="text-xs text-slate-400 italic">{{ __('No online meeting link provided for this event.') }}</p>
                    @endif
                @endif

                <!-- Description -->
                <div>
                    <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">{{ __('About This Event') }}</h3>
                    <div class="text-slate-700 text-sm whitespace-pre-line leading-relaxed">
                        {{ $event->description ?: __('No detailed description provided.') }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
